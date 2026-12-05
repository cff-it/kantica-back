<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\EventType;
use App\Models\Place;
use App\Models\User;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Liste des événements (KAN-118) : `GET /api/events?period=upcoming|past&type=&page=`, pour tout membre. « À venir » : les
 * événements pas encore finis, en cours d'abord, puis du plus proche au plus lointain ; « Passés » : les autres, du plus
 * récent au plus ancien. Un événement sans fin finit avec son jour, à l'heure de la chorale. 20 par page.
 */
class EventListTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->me = $this->userWithRole(RoleName::Member);
        Sanctum::actingAs($this->me);
    }

    public function test_upcoming_events_start_with_the_ongoing_ones(): void
    {
        $later = $this->event('2026-12-20 14:00:00', 'Concert de Noël');
        $soon = $this->event('2026-12-06 06:00:00', 'Messe dominicale');
        // 8 h à Antananarivo, sans fin : en cours jusqu'à la fin du jour
        $morning = $this->event('2026-12-05 05:00:00', 'Répétition du matin');
        // Commencée hier, finie demain
        $retreat = $this->event('2026-12-04 06:00:00', 'Récollection', '2026-12-06 12:00:00');
        $this->event('2026-12-04 14:00:00', 'Répétition d\'hier');
        $this->event('2026-12-05 05:00:00', 'Messe du matin', '2026-12-05 07:00:00');

        $this->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$retreat->id, $morning->id, $soon->id, $later->id,])
            ->assertJsonPath('data.*.status', ['ongoing', 'ongoing', 'upcoming', 'upcoming',])
            ->assertJsonPath('meta.total', 4);
        $this->getJson('/api/events?period=upcoming')->assertJsonPath('meta.total', 4);
    }

    public function test_past_events_go_from_the_most_recent_to_the_oldest(): void
    {
        $older = $this->event('2026-11-28 14:00:00', 'Répétition');
        $yesterday = $this->event('2026-12-04 14:00:00', 'Répétition d\'hier');
        $endedToday = $this->event('2026-12-05 05:00:00', 'Messe du matin', '2026-12-05 07:00:00');
        $this->event('2026-12-06 06:00:00', 'Messe dominicale');

        $this->getJson('/api/events?period=past')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$endedToday->id, $yesterday->id, $older->id,])
            ->assertJsonPath('data.*.status', ['finished', 'finished', 'finished',]);
    }

    // Sans fin, un événement finit à minuit, heure d'Antananarivo (21 h UTC) : celui de 23 h 59 hier est passé, celui de
    // minuit aujourd'hui en cours
    public function test_an_event_without_end_finishes_with_its_day_in_the_choir_timezone(): void
    {
        $lastNight = $this->event('2026-12-04 20:59:59', 'Veillée');
        $midnight = $this->event('2026-12-04 21:00:00', 'Nuit de prière');

        $this->getJson('/api/events')->assertJsonPath('data.*.id', [$midnight->id,])->assertJsonPath('data.0.status', 'ongoing');
        $this->getJson('/api/events?period=past')->assertJsonPath('data.*.id', [$lastNight->id,]);
    }

    // Une fin à l'instant même : l'événement est encore en cours
    public function test_an_event_ending_now_is_still_ongoing(): void
    {
        $event = $this->event('2026-12-05 08:00:00', 'Répétition', '2026-12-05 11:00:00');

        $this->getJson('/api/events')->assertJsonPath('data.*.id', [$event->id,])->assertJsonPath('data.0.status', 'ongoing');

        $this->travel(1)->seconds();
        $this->getJson('/api/events?period=past')->assertJsonPath('data.*.id', [$event->id,])->assertJsonPath('data.0.status', 'finished');
    }

    // Un événement annulé reste dans sa période, avec son statut et la date de l'annulation
    public function test_a_cancelled_event_stays_in_its_period(): void
    {
        $upcoming = Event::factory()->startingAt('2026-12-12 14:00:00')->cancelled('2026-12-01 08:00:00')->create();
        $past = Event::factory()->startingAt('2026-11-28 14:00:00')->cancelled('2026-11-27 08:00:00')->create();

        $this->getJson('/api/events')
            ->assertJsonPath('data.*.id', [$upcoming->id,])
            ->assertJsonPath('data.0.status', 'cancelled')
            ->assertJsonPath('data.0.cancelled_at', '2026-12-01T08:00:00+00:00');
        $this->getJson('/api/events?period=past')->assertJsonPath('data.*.id', [$past->id,])->assertJsonPath('data.0.status', 'cancelled');
    }

    public function test_each_line_has_the_event_its_type_its_place_and_its_status(): void
    {
        $place = Place::create([
            'name'      => 'Cathédrale d\'Andohalo',
            'address'   => 'Andohalo, Antananarivo',
            'latitude'  => -18.9186,
            'longitude' => 47.5303,
        ]);
        $event = Event::factory()
            ->ofType(EventTypeCode::Mass, 'Messe de l\'Avent')
            ->startingAt('2026-12-06 06:00:00')
            ->create(['date_end' => '2026-12-06 08:00:00', 'place_id' => $place->id,]);

        $this->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.0', [
                'id'           => $event->id,
                'uuid'         => $event->uuid,
                'name'         => 'Messe de l\'Avent',
                'type'         => [
                    'id'     => EventFactory::typeId(EventTypeCode::Mass),
                    'name'   => 'Messe',
                    'color'  => '#2e7d5b',
                    'code'   => 'messe',
                    'hidden' => false,
                ],
                'date_start'   => '2026-12-06T06:00:00+00:00',
                'date_end'     => '2026-12-06T08:00:00+00:00',
                'place'        => [
                    'id'        => $place->id,
                    'name'      => 'Cathédrale d\'Andohalo',
                    'address'   => 'Andohalo, Antananarivo',
                    'latitude'  => -18.9186,
                    'longitude' => 47.5303,
                ],
                'status'               => 'upcoming',
                'cancelled_at'         => null,
                'subscriptions_status' => 'none',
                'me'                   => ['present' => null, 'subscribed' => false,],
            ]);
    }

    public function test_an_event_without_place_nor_end_has_null_values(): void
    {
        $this->event('2026-12-10 14:00:00', 'Répétition');

        $this->getJson('/api/events')
            ->assertJsonPath('data.0.place', null)
            ->assertJsonPath('data.0.date_end', null);
    }

    // La situation du membre connecté : présent, absent une fois les présences saisies sans lui, inconnue avant la saisie
    public function test_me_says_whether_the_member_was_present(): void
    {
        $present = Event::factory()->startingAt('2026-11-28 14:00:00')->recorded()->create(['name' => 'Présent',]);
        $absent = Event::factory()->startingAt('2026-11-21 14:00:00')->recorded()->create(['name' => 'Absent',]);
        $notRecorded = Event::factory()->startingAt('2026-11-14 14:00:00')->create(['name' => 'Pas saisi',]);
        $checkedIn = Event::factory()->startingAt('2026-11-07 14:00:00')->create(['name' => 'Pointé',]);
        $other = $this->userWithRole(RoleName::Member);
        EventCheck::create(['event_id' => $present->id, 'user_id' => $this->me->id, 'date_in' => $present->date_start,]);
        EventCheck::create(['event_id' => $absent->id, 'user_id' => $other->id, 'date_in' => $absent->date_start,]);
        EventCheck::create(['event_id' => $checkedIn->id, 'user_id' => $this->me->id, 'date_in' => $checkedIn->date_start,]);

        $this->getJson('/api/events?period=past')
            ->assertJsonPath('data.*.id', [$present->id, $absent->id, $notRecorded->id, $checkedIn->id,])
            ->assertJsonPath('data.*.me.present', [true, false, null, true,]);
    }

    public function test_the_list_filters_by_type(): void
    {
        $this->event('2026-12-10 14:00:00', 'Répétition');
        $concert = Event::factory()->ofType(EventTypeCode::Concert, 'Concert')->startingAt('2026-12-12 14:00:00')->create();
        $hidden = EventType::create(['name' => 'Sortie', 'color' => '#123456', 'position' => 6, 'hidden' => true,]);
        $outing = Event::factory()->startingAt('2026-12-13 14:00:00')->create(['event_type_id' => $hidden->id,]);

        $this->getJson('/api/events?type='.EventFactory::typeId(EventTypeCode::Concert))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$concert->id,])
            ->assertJsonPath('meta.total', 1);
        // Un type masqué reste un filtre : ses événements existent
        $this->getJson('/api/events?type='.$hidden->id)->assertJsonPath('data.*.id', [$outing->id,]);
        $this->getJson('/api/events?type=')->assertJsonPath('meta.total', 3);
    }

    public function test_the_list_has_twenty_events_per_page(): void
    {
        foreach (range(1, 21) as $day) {
            $this->event(sprintf('2026-12-%02d 14:00:00', $day + 5), 'Répétition '.$day);
        }

        $this->getJson('/api/events')
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.name', 'Répétition 1')
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/events?page=2')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Répétition 21');
        // Les liens des pages gardent la période et le type
        $typeId = EventFactory::typeId(EventTypeCode::Repetition);
        $this->getJson("/api/events?period=upcoming&type={$typeId}")
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('links.next', url("/api/events?period=upcoming&type={$typeId}&page=2"));
    }

    // Le même jour, l'ordre de création départage
    public function test_events_at_the_same_time_keep_their_creation_order(): void
    {
        $first = $this->event('2026-12-10 14:00:00', 'Pupitre des soprani');
        $second = $this->event('2026-12-10 14:00:00', 'Pupitre des basses');

        $this->getJson('/api/events')->assertJsonPath('data.*.id', [$first->id, $second->id,]);
        $this->travelTo(Carbon::parse('2026-12-11 11:00:00', 'UTC'));
        $this->getJson('/api/events?period=past')->assertJsonPath('data.*.id', [$second->id, $first->id,]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidQueries')]
    public function test_an_invalid_query_is_refused(array $query, string $errorKey, string $message): void
    {
        $this->getJson('/api/events?'.http_build_query($query))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'période inconnue' => [['period' => 'all',], 'period', 'La période doit être « upcoming » (à venir) ou « past » (passés).',],
            'type inconnu'     => [['type' => 99999,], 'type', 'Ce type d\'événement n\'existe pas.',],
            'type en texte'    => [['type' => 'messe',], 'type', 'Ce type d\'événement n\'existe pas.',],
            'type trop grand'  => [['type' => '99999999999999999999',], 'type', 'Ce type d\'événement n\'existe pas.',],
            'page trop grande' => [['page' => 100001,], 'page', 'La page demandée est trop grande.',],
        ];
    }

    public function test_every_role_reads_the_list(): void
    {
        $this->event('2026-12-10 14:00:00', 'Répétition');

        foreach ([RoleName::Member, RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));

            $this->getJson('/api/events')->assertOk()->assertJsonPath('meta.total', 1);
        }
    }

    public function test_an_account_without_role_a_pending_account_or_a_guest_cannot_read_the_list(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/events')->assertForbidden();

        Sanctum::actingAs($this->member('Andria', 'Tiana', null, UserStatus::Pending));
        $this->getJson('/api/events')->assertForbidden()->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/events')->assertUnauthorized();
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_events(): void
    {
        // Premier appel à part : il charge les rôles du compte, gardés ensuite par l'instance de Sanctum::actingAs
        $this->listQueryCount();
        $this->event('2026-12-10 14:00:00', 'Répétition', null, 'Salle paroissiale');
        $few = $this->listQueryCount();

        foreach (range(11, 25) as $day) {
            $this->event("2026-12-{$day} 14:00:00", 'Répétition '.$day, null, 'Lieu '.$day);
            Event::factory()->ofType(EventTypeCode::Concert, 'Concert '.$day)->startingAt("2026-12-{$day} 18:00:00")->create();
        }
        $many = $this->listQueryCount();

        $this->assertSame($few, $many);
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    private function event(string $dateStart, string $name, ?string $dateEnd = null, ?string $place = null): Event
    {
        return Event::factory()
            ->startingAt($dateStart)
            ->when($place !== null, fn (EventFactory $factory) => $factory->at($place))
            ->create(['name' => $name, 'date_end' => $dateEnd,]);
    }

    private function listQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/events')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
