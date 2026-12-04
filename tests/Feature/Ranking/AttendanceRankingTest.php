<?php

namespace Tests\Feature\Ranking;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Top 7 de la présence (KAN-3, US-13) : `GET /api/rankings/attendance`.
 *
 * Horloge figée au 28 novembre 2026 à 10 h UTC, soit 13 h à Antananarivo (UTC+3) : la journée de la chorale se termine à
 * 20 h 59 min 59 s UTC, et le 1er janvier 2023 commence à Antananarivo le 31 décembre 2022 à 21 h UTC.
 */
class AttendanceRankingTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
    }

    // ── Classement ──────────────────────────────────────────────────────────

    public function test_the_seven_most_present_members_are_ranked_by_their_total(): void
    {
        $events = $this->events(9);
        $members = [];

        // Le membre n° i a i présences : du moins présent (1) au plus présent (9)
        foreach (range(1, 9) as $count) {
            $members[$count] = $this->member("Nom{$count}", "Prénom{$count}");
            $this->markPresent($members[$count], ...array_slice($events, 0, $count));
        }

        $response = $this->getJson('/api/rankings/attendance')->assertOk();

        $this->assertSame([1, 2, 3, 4, 5, 6, 7,], $response->json('data.*.rank'));
        $this->assertSame([9, 8, 7, 6, 5, 4, 3,], $response->json('data.*.total'));
        $this->assertSame(
            array_map(fn (int $count) => $members[$count]->id, [9, 8, 7, 6, 5, 4, 3,]),
            $response->json('data.*.id'),
        );
    }

    public function test_each_line_has_the_rank_the_names_the_initials_and_the_total(): void
    {
        $member = $this->member('Razanamparany', 'Marie Hélène');
        $this->markPresent($member, ...$this->events(3));

        $this->getJson('/api/rankings/attendance')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'rank'       => 1,
                        'id'         => $member->id,
                        'first_name' => 'Marie Hélène',
                        'last_name'  => 'Razanamparany',
                        'initials'   => 'MR',
                        'total'      => 3,
                    ],
                ],
                'meta' => ['since' => '2023-01-01', 'limit' => 7,],
            ]);
    }

    public function test_initials_keep_the_accents_and_survive_a_missing_name(): void
    {
        $accented = $this->member('éva', 'Éric');
        $withoutFirstName = User::factory()->create(['last_name' => 'Rabe',]);
        $withoutFirstName->assignRole(RoleName::Member->value);
        $this->markPresent($accented, ...$this->events(2));
        $this->markPresent($withoutFirstName, ...$this->events(1));

        $response = $this->getJson('/api/rankings/attendance')->assertOk();

        $this->assertSame('ÉÉ', $response->json('data.0.initials'));
        $this->assertNull($response->json('data.1.first_name'));
        $this->assertSame('R', $response->json('data.1.initials'));
    }

    public function test_an_empty_ranking_has_no_line(): void
    {
        $this->member('Rabe', 'Mialy');
        $this->events(2);

        $this->getJson('/api/rankings/attendance')
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['since' => '2023-01-01', 'limit' => 7,],]);
    }

    public function test_a_member_without_presence_is_not_ranked_and_the_ranking_can_be_shorter(): void
    {
        $present = $this->member('Rabe', 'Mialy');
        $this->member('Andria', 'Feno');
        $this->markPresent($present, ...$this->events(1));

        $this->assertSame([$present->id,], $this->getJson('/api/rankings/attendance')->json('data.*.id'));
    }

    // ── Égalités ────────────────────────────────────────────────────────────

    // Décision du cadrage (1er décembre 2026) : à égalité, ordre alphabétique du nom puis du prénom, sans casse ni accents
    public function test_a_tie_is_broken_by_last_name_then_first_name_without_case_nor_accents(): void
    {
        $events = $this->events(2);
        $razafy = $this->member('Razafy', 'Tojo');
        $feno = $this->member('andriamanana', 'Feno');
        $eric = $this->member('Andriamanana', 'Éric');
        $this->markPresent($razafy, ...$events);
        $this->markPresent($feno, ...$events);
        $this->markPresent($eric, ...$events);

        $response = $this->getJson('/api/rankings/attendance')->assertOk();

        $this->assertSame([$eric->id, $feno->id, $razafy->id,], $response->json('data.*.id'));
        $this->assertSame([1, 2, 3,], $response->json('data.*.rank'));
        $this->assertSame([2, 2, 2,], $response->json('data.*.total'));
    }

    public function test_a_tie_on_the_seventh_place_keeps_the_first_in_alphabetical_order(): void
    {
        $events = $this->events(9);

        foreach (range(1, 6) as $index) {
            $this->markPresent($this->member("Haut{$index}", 'Membre'), ...array_slice($events, 0, 10 - $index));
        }

        $second = $this->member('Zafy', 'Hery');
        $first = $this->member('Rakoto', 'Lova');
        $this->markPresent($second, ...array_slice($events, 0, 2));
        $this->markPresent($first, ...array_slice($events, 0, 2));

        $response = $this->getJson('/api/rankings/attendance')->assertOk();

        $this->assertCount(7, $response->json('data'));
        $this->assertSame($first->id, $response->json('data.6.id'));
        $this->assertNotContains($second->id, $response->json('data.*.id'));
    }

    // ── Période ─────────────────────────────────────────────────────────────

    public function test_the_period_starts_on_january_first_2023_at_midnight_at_the_choir_time(): void
    {
        $member = $this->member('Rabe', 'Mialy');
        // 31 décembre 2022 à 23 h 59 min 59 s à Antananarivo : hors période
        $before = $this->event('2022-12-31 20:59:59');
        // 1er janvier 2023 à minuit à Antananarivo : dans la période
        $first = $this->event('2022-12-31 21:00:00');
        $this->markPresent($member, $before, $first);

        $this->getJson('/api/rankings/attendance')->assertOk()->assertJsonPath('data.0.total', 1);
    }

    public function test_the_period_ends_with_the_current_day_at_the_choir_time(): void
    {
        $member = $this->member('Rabe', 'Mialy');
        // Dernière seconde du 28 novembre à Antananarivo : comptée ; minuit du 29 : pas encore
        $today = $this->event('2026-11-28 20:59:59');
        $tomorrow = $this->event('2026-11-28 21:00:00');
        $this->markPresent($member, $today, $tomorrow);

        $this->getJson('/api/rankings/attendance')->assertOk()->assertJsonPath('data.0.total', 1);
    }

    // KAN-122 : « Présence aux répétitions » ; les messes, concerts et autres événements ne comptent pas
    public function test_only_rehearsals_count(): void
    {
        $member = $this->member('Rabe', 'Mialy');
        $other = $this->member('Rakoto', 'Hery');

        foreach (EventTypeCode::cases() as $index => $type) {
            $this->markPresent($member, $this->event('2026-11-0'.($index + 1).' 14:00:00', $type));
        }
        // Des présences hors des répétitions seulement : pas de ligne
        $this->markPresent(
            $other,
            $this->event('2026-11-07 07:00:00', EventTypeCode::Mass),
            $this->event('2026-11-08 07:00:00', EventTypeCode::Concert),
            $this->event('2026-11-09 07:00:00', EventTypeCode::Other),
        );

        $this->getJson('/api/rankings/attendance')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$member->id,])
            ->assertJsonPath('data.0.total', 1);
    }

    public function test_the_ranking_follows_a_new_attendance_entry_at_once(): void
    {
        $events = $this->events(2);
        $mialy = $this->member('Rabe', 'Mialy');
        $feno = $this->member('Andria', 'Feno');
        $this->markPresent($mialy, ...$events);
        $this->markPresent($feno, $events[0]);
        $this->assertSame($mialy->id, $this->getJson('/api/rankings/attendance')->json('data.0.id'));

        $this->markPresent($feno, $events[1], $this->event('2026-11-27 14:00:00'));

        $this->assertSame($feno->id, $this->getJson('/api/rankings/attendance')->json('data.0.id'));
    }

    // ── Membres classés ─────────────────────────────────────────────────────

    // Les membres de la liste de saisie des présences : actifs et comptes en attente, sans le compte administrateur originel
    public function test_only_the_members_of_the_attendance_list_are_ranked(): void
    {
        config(['kantica.super_admin.mail' => 'superadmin@example.com',]);
        $events = $this->events(3);
        $superAdmin = User::factory()->create(['mail' => 'superadmin@example.com', 'last_name' => 'Admin',]);
        $superAdmin->assignRole(RoleName::Admin->value);
        $pending = $this->member('Andria', 'Tiana', 'T', UserStatus::Pending);
        $active = $this->member('Rabe', 'Mialy');
        $this->markPresent($superAdmin, ...$events);
        $this->markPresent($pending, ...array_slice($events, 0, 2));
        $this->markPresent($active, $events[0]);

        $this->assertSame(
            [$pending->id, $active->id,],
            $this->getJson('/api/rankings/attendance')->json('data.*.id'),
        );
    }

    // Ni N+1 ni requête par membre : les totaux, puis les candidats et leurs prénoms
    public function test_the_number_of_queries_does_not_depend_on_the_number_of_members(): void
    {
        $events = $this->events(3);
        // Premier appel : les rôles du compte connecté sont lus une fois pour toutes
        $this->rankingQueryCount();

        foreach (range(1, 3) as $index) {
            $this->markPresent($this->member("Nom{$index}", 'Membre'), ...$events);
        }

        $few = $this->rankingQueryCount();

        foreach (range(4, 15) as $index) {
            $this->markPresent($this->member("Nom{$index}", 'Membre Bis'), ...array_slice($events, 0, $index % 3 + 1));
        }

        $many = $this->rankingQueryCount();

        $this->assertSame($few, $many);
        $this->assertLessThanOrEqual(3, $many);
    }

    // ── Droits ──────────────────────────────────────────────────────────────

    public function test_the_three_roles_read_the_ranking(): void
    {
        foreach ([RoleName::Member, RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));

            $this->getJson('/api/rankings/attendance')->assertOk();
        }
    }

    public function test_an_account_without_role_cannot_read_the_ranking(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/rankings/attendance')->assertForbidden();
    }

    public function test_a_pending_account_cannot_read_the_ranking(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/rankings/attendance')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    public function test_a_guest_cannot_read_the_ranking(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/rankings/attendance')->assertUnauthorized();
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    /**
     * Événements saisis, un par jour en remontant depuis le 27 novembre 2026.
     *
     * @return list<Event>
     */
    private function events(int $count): array
    {
        return array_map(
            fn (int $index) => $this->event(Carbon::parse('2026-11-27 14:00:00', 'UTC')->subDays($index)->toDateTimeString()),
            range(0, $count - 1),
        );
    }

    private function event(string $dateStart, EventTypeCode $type = EventTypeCode::Repetition): Event
    {
        return Event::factory()->ofType($type, 'Répétition')->startingAt($dateStart)->recorded($dateStart)->create();
    }

    private function markPresent(User $member, Event ...$events): void
    {
        foreach ($events as $event) {
            EventCheck::create(['event_id' => $event->id, 'user_id' => $member->id, 'date_in' => $event->date_start,]);
        }
    }

    private function rankingQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/rankings/attendance')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
