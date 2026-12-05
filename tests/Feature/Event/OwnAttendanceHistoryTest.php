<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\User;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Historique de présence du membre connecté (KAN-22, US-12) : `GET /api/me/attendances?page=`.
 *
 * Horloge figée au 28 novembre 2026 à 10 h UTC, soit 13 h à Antananarivo (UTC+3) : la journée de la chorale se termine à
 * 20 h 59 min 59 s UTC.
 */
class OwnAttendanceHistoryTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        $this->me = $this->member('Rabe', 'Mialy');
        Sanctum::actingAs($this->me);
    }

    // ── Événements listés ───────────────────────────────────────────────────

    // Décision du cadrage : l'historique commence à la première présence ; seuls les événements saisis y figurent
    public function test_the_recorded_events_from_the_first_presence_are_listed_most_recent_first(): void
    {
        $this->event('2026-10-31 13:00:00');
        $first = $this->event('2026-11-01 07:00:00', EventTypeCode::Mass, 'Messe dominicale');
        $absent = $this->event('2026-11-07 13:00:00');
        $this->event('2026-11-14 13:00:00', recorded: false);
        $present = $this->event('2026-11-21 13:00:00');
        $this->markPresent($first, $present);

        $response = $this->getJson('/api/me/attendances')->assertOk();

        $this->assertSame([$present->id, $absent->id, $first->id,], $response->json('data.*.id'));
        $this->assertSame([true, false, true,], $response->json('data.*.present'));
    }

    // Une présence d'un événement dont la saisie n'est pas faite (pointage) ne fixe pas le début de l'historique : sinon les
    // événements saisis d'avant, où le membre est absent, compteraient comme des absences
    public function test_a_presence_on_an_event_not_recorded_does_not_start_the_history(): void
    {
        $checkedIn = $this->event('2026-10-31 13:00:00', recorded: false);
        $absent = $this->event('2026-11-07 13:00:00');
        $first = $this->event('2026-11-14 13:00:00');
        $this->markPresent($checkedIn, $first);

        $this->assertSame([$first->id,], $this->getJson('/api/me/attendances')->json('data.*.id'));
        $this->assertNotContains($absent->id, $this->getJson('/api/me/attendances')->json('data.*.id'));
    }

    public function test_each_line_has_the_event_and_the_status(): void
    {
        $event = $this->event('2026-11-01 07:00:00', EventTypeCode::Mass, 'Messe dominicale');
        $this->markPresent($event);

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('data', [[
                'id'         => $event->id,
                'uuid'       => $event->uuid,
                'name'       => 'Messe dominicale',
                'type'       => [
                    'id'     => EventFactory::typeId(EventTypeCode::Mass),
                    'name'   => 'Messe',
                    'color'  => '#2e7d5b',
                    'code'   => 'messe',
                    'hidden' => false,
                ],
                'date_start' => '2026-11-01T07:00:00+00:00',
                'present'    => true,
            ],]);
    }

    // Les événements du jour comptent dès le jour même, ceux de demain pas encore
    public function test_the_history_stops_at_the_end_of_the_current_day_of_the_choir(): void
    {
        $first = $this->event('2026-11-21 13:00:00');
        $today = $this->event('2026-11-28 20:59:59');
        $tomorrow = $this->event('2026-11-28 21:00:00');
        $this->markPresent($first, $today, $tomorrow);

        $this->assertSame(
            [$today->id, $first->id,],
            $this->getJson('/api/me/attendances')->json('data.*.id'),
        );
    }

    public function test_a_member_without_presence_has_an_empty_history(): void
    {
        $this->event('2026-11-21 13:00:00');

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.summary', ['present' => 0, 'events' => 0,])
            ->assertJsonPath('meta.presences_since', ['since' => '2023-01-01', 'total' => 0,]);
    }

    // « Je ne vois que mon propre historique » : les présences des autres ne changent rien, aucun identifiant n'est lu
    public function test_only_my_own_history_is_returned(): void
    {
        $other = $this->member('Andria', 'Feno');
        $first = $this->event('2026-11-07 13:00:00');
        $second = $this->event('2026-11-14 13:00:00');
        $this->markPresent($first);
        EventCheck::create(['event_id' => $second->id, 'user_id' => $other->id, 'date_in' => now(),]);

        $this->getJson("/api/me/attendances?user_id={$other->id}")
            ->assertOk()
            ->assertJsonPath('data.*.present', [false, true,])
            ->assertJsonPath('meta.presences_since.total', 1);
    }

    // ── Résumé et total ─────────────────────────────────────────────────────

    public function test_the_summary_counts_the_presences_of_the_last_ten_events(): void
    {
        $events = $this->events(12);
        // Les 2 plus anciens (hors des 10 derniers) et 7 des 10 derniers
        $this->markPresent($events[11], $events[10], ...array_slice($events, 0, 7));

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('meta.summary', ['present' => 7, 'events' => 10,]);
    }

    public function test_the_summary_covers_fewer_events_when_the_history_is_short(): void
    {
        $events = $this->events(3);
        $this->markPresent($events[2], $events[0]);

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('meta.summary', ['present' => 2, 'events' => 3,]);
    }

    // Même compte que le Top 7 de la présence (KAN-3) : depuis le 1er janvier 2023, heure de la chorale
    public function test_the_presences_since_january_2023_match_the_attendance_ranking(): void
    {
        $before = $this->event('2022-12-31 20:59:59');
        $january = $this->event('2022-12-31 21:00:00');
        $november = $this->event('2026-11-21 13:00:00');
        $this->markPresent($before, $january, $november);

        $this->getJson('/api/me/attendances')->assertOk()->assertJsonPath('meta.presences_since.total', 2);
        $this->getJson('/api/rankings/attendance')->assertOk()->assertJsonPath('data.0.total', 2);
    }

    // Le total reste celui du Top 7, qui compte toutes les présences aux répétitions de la période : un pointage sur un
    // événement non saisi y entre, même si l'événement n'est pas dans la liste (choix assumé, revue de la PR)
    public function test_the_total_counts_a_presence_on_an_event_not_recorded_like_the_ranking(): void
    {
        $recorded = $this->event('2026-11-14 13:00:00');
        $checkedIn = $this->event('2026-11-21 13:00:00', recorded: false);
        $this->markPresent($recorded, $checkedIn);

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$recorded->id,])
            ->assertJsonPath('meta.presences_since.total', 2);
        $this->getJson('/api/rankings/attendance')->assertOk()->assertJsonPath('data.0.total', 2);
    }

    // KAN-122 : le total ne compte que les répétitions, comme le Top 7 ; la liste et le résumé gardent tous les événements
    public function test_the_total_counts_only_rehearsals_while_the_list_keeps_every_event(): void
    {
        $rehearsal = $this->event('2026-11-14 13:00:00');
        $mass = $this->event('2026-11-15 07:00:00', EventTypeCode::Mass, 'Messe dominicale');
        $concert = $this->event('2026-11-21 13:00:00', EventTypeCode::Concert, 'Concert de Noël');
        $this->markPresent($rehearsal, $mass, $concert);

        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$concert->id, $mass->id, $rehearsal->id,])
            ->assertJsonPath('data.*.type.code', ['concert', 'messe', 'repetition',])
            ->assertJsonPath('meta.summary', ['present' => 3, 'events' => 3,])
            ->assertJsonPath('meta.presences_since.total', 1);
        $this->getJson('/api/rankings/attendance')->assertOk()->assertJsonPath('data.0.total', 1);
    }

    // ── Pagination ──────────────────────────────────────────────────────────

    public function test_the_history_is_paginated_by_twenty_with_the_same_summary_on_every_page(): void
    {
        $events = $this->events(25);
        $this->markPresent(...$events);

        $first = $this->getJson('/api/me/attendances')->assertOk();
        $second = $this->getJson('/api/me/attendances?page=2')->assertOk();

        $this->assertCount(20, $first->json('data'));
        $this->assertCount(5, $second->json('data'));
        $first->assertJsonPath('meta.per_page', 20)->assertJsonPath('meta.total', 25)->assertJsonPath('meta.last_page', 2);
        $this->assertSame($first->json('meta.summary'), $second->json('meta.summary'));
        $this->assertSame($events[20]->id, $second->json('data.0.id'));
    }

    public function test_an_invalid_page_is_refused(): void
    {
        foreach (['0', 'abc', '100001',] as $page) {
            $this->getJson("/api/me/attendances?page={$page}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['page',]);
        }
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_events(): void
    {
        $this->markPresent(...$this->events(3));
        $this->historyQueryCount();
        $few = $this->historyQueryCount();

        $this->markPresent(...$this->events(20, '2026-06-01 13:00:00'));
        $many = $this->historyQueryCount();

        $this->assertSame($few, $many);
    }

    // ── Droits ──────────────────────────────────────────────────────────────

    public function test_every_role_reads_its_own_history(): void
    {
        foreach ([RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->member("Nom {$role->value}", 'Prénom', role: $role));

            $this->getJson('/api/me/attendances')->assertOk();
        }
    }

    public function test_a_pending_account_or_a_guest_cannot_read_a_history(): void
    {
        Sanctum::actingAs($this->member('Andria', 'Tiana', 'T', UserStatus::Pending));

        $this->getJson('/api/me/attendances')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me/attendances')->assertUnauthorized();
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    private function event(
        string $dateStart,
        EventTypeCode $type = EventTypeCode::Repetition,
        string $name = 'Répétition',
        bool $recorded = true,
    ): Event {
        return Event::factory()
            ->ofType($type, $name)
            ->startingAt($dateStart)
            ->when($recorded, fn ($factory) => $factory->recorded($dateStart))
            ->create();
    }

    /**
     * Événements saisis, un par jour en remontant depuis `$from` : du plus récent au plus ancien.
     *
     * @return list<Event>
     */
    private function events(int $count, string $from = '2026-11-27 13:00:00'): array
    {
        return array_map(
            fn (int $index) => $this->event(Carbon::parse($from, 'UTC')->subDays($index)->toDateTimeString()),
            range(0, $count - 1),
        );
    }

    private function markPresent(Event ...$events): void
    {
        foreach ($events as $event) {
            EventCheck::create(['event_id' => $event->id, 'user_id' => $this->me->id, 'date_in' => $event->date_start,]);
        }
    }

    private function historyQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/me/attendances')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
