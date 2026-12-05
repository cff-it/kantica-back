<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventSubscription;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Réglage des inscriptions d'un événement (KAN-119), dans « Nouvel événement » et « Modifier l'événement » : l'événement en
 * accepte ou non (fermées par défaut pour une répétition, ouvertes pour les autres types), avec une ouverture et une clôture
 * facultatives (vides : tout de suite, et jusqu'au début de l'événement). Les dates sans décalage se lisent à l'heure de la
 * chorale (Antananarivo, UTC+3).
 */
class EventSubscriptionWindowTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const string MIGRATION = 'migrations/2026_12_05_200001_add_subscription_window_to_events_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
    }

    // Sans réglage envoyé (écran d'avant KAN-119) : fermées pour une répétition, ouvertes pour les autres types
    public function test_the_type_decides_by_default(): void
    {
        $this->create(['name' => 'Répétition',])
            ->assertCreated()
            ->assertJsonPath('data.subscriptions_enabled', false)
            ->assertJsonPath('data.subscriptions_status', 'none');

        foreach ([EventTypeCode::Concert, EventTypeCode::Mass, EventTypeCode::Other,] as $type) {
            $this->create(['event_type_id' => EventFactory::typeId($type), 'name' => $type->value,])
                ->assertCreated()
                ->assertJsonPath('data.subscriptions_enabled', true)
                ->assertJsonPath('data.subscriptions_open_at', null)
                ->assertJsonPath('data.subscriptions_close_at', null)
                ->assertJsonPath('data.subscriptions_status', 'open');
        }
    }

    public function test_the_window_is_saved_at_the_time_of_the_choir(): void
    {
        $this->create([
            'subscriptions_enabled'  => true,
            'subscriptions_open_at'  => '2026-12-06 08:00',
            'subscriptions_close_at' => '2026-12-09 20:00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.subscriptions_enabled', true)
            ->assertJsonPath('data.subscriptions_open_at', '2026-12-06T05:00:00+00:00')
            ->assertJsonPath('data.subscriptions_close_at', '2026-12-09T17:00:00+00:00')
            ->assertJsonPath('data.subscriptions_status', 'planned')
            ->assertJsonPath('data.can.subscribe', false);

        // Un concert sans inscriptions, au choix de qui le crée
        $this->create(['event_type_id' => EventFactory::typeId(EventTypeCode::Concert), 'subscriptions_enabled' => false,])
            ->assertCreated()
            ->assertJsonPath('data.subscriptions_enabled', false);
    }

    // Sans inscriptions, les dates envoyées ne sont pas gardées, ni contrôlées contre le début
    public function test_the_dates_are_ignored_without_subscriptions(): void
    {
        $this->create([
            'subscriptions_enabled'  => false,
            'subscriptions_open_at'  => '2026-12-20 08:00',
            'subscriptions_close_at' => '2026-12-21 08:00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.subscriptions_open_at', null)
            ->assertJsonPath('data.subscriptions_close_at', null);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidWindows(): array
    {
        return [
            'choix illisible'               => [['subscriptions_enabled' => 'peut-être',], 'subscriptions_enabled', 'Le choix des inscriptions doit être oui ou non.',],
            'ouverture illisible'           => [['subscriptions_open_at' => 'demain',], 'subscriptions_open_at', 'La date d\'ouverture des inscriptions n\'est pas valide.',],
            'clôture illisible'             => [['subscriptions_close_at' => '32/12',], 'subscriptions_close_at', 'La date de clôture des inscriptions n\'est pas valide.',],
            'ouverture après la clôture'    => [['subscriptions_open_at' => '2026-12-08 10:00', 'subscriptions_close_at' => '2026-12-07 10:00',], 'subscriptions_open_at', 'L\'ouverture des inscriptions doit précéder leur clôture.',],
            'ouverture à la clôture'        => [['subscriptions_open_at' => '2026-12-07 10:00', 'subscriptions_close_at' => '2026-12-07 10:00',], 'subscriptions_open_at', 'L\'ouverture des inscriptions doit précéder leur clôture.',],
            'ouverture après le début'      => [['subscriptions_open_at' => '2026-12-10 17:30',], 'subscriptions_open_at', 'L\'ouverture des inscriptions doit précéder le début de l\'événement.',],
            'clôture après le début'        => [['subscriptions_close_at' => '2026-12-10 17:01',], 'subscriptions_close_at', 'Les inscriptions doivent être closes au plus tard au début de l\'événement.',],
            // Une date en UTC se compare à l'heure de la chorale : 14:01 UTC, c'est 17 h 01 à Antananarivo
            'clôture en UTC après le début' => [['subscriptions_close_at' => '2026-12-10T14:01:00Z',], 'subscriptions_close_at', 'Les inscriptions doivent être closes au plus tard au début de l\'événement.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $window
     */
    #[DataProvider('invalidWindows')]
    public function test_an_invalid_window_is_refused(array $window, string $key, string $message): void
    {
        $this->create(['subscriptions_enabled' => true, ...$window,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message,]);
        $this->assertSame(0, Event::count());
    }

    // La clôture peut tomber pile au début de l'événement
    public function test_the_closing_may_be_the_start(): void
    {
        $this->create(['subscriptions_enabled' => true, 'subscriptions_close_at' => '2026-12-10 17:00',])->assertCreated();
    }

    // Modification : sans les clés, le réglage reste (écran d'avant KAN-119) ; fermer les inscriptions efface leurs dates et
    // garde les inscrits
    public function test_the_update_keeps_or_replaces_the_window(): void
    {
        $event = Event::factory()
            ->startingAt('2026-12-10 14:00:00')
            ->withSubscriptions('2026-12-06 05:00:00', '2026-12-09 17:00:00')
            ->create();
        EventSubscription::create([
            'user_id'       => $this->member('Rakoto', 'Fara', null)->id,
            'event_id'      => $event->id,
            'subscribed_at' => now(),
        ]);

        $this->update($event, ['name' => 'Répétition générale',])
            ->assertOk()
            ->assertJsonPath('data.subscriptions_enabled', true)
            ->assertJsonPath('data.subscriptions_open_at', '2026-12-06T05:00:00+00:00')
            ->assertJsonPath('data.subscriptions_close_at', '2026-12-09T17:00:00+00:00');

        $this->update($event, ['subscriptions_enabled' => true, 'subscriptions_open_at' => null, 'subscriptions_close_at' => null,])
            ->assertOk()
            ->assertJsonPath('data.subscriptions_open_at', null)
            ->assertJsonPath('data.subscriptions_status', 'open');

        $this->update($event, ['subscriptions_enabled' => false,])
            ->assertOk()
            ->assertJsonPath('data.subscriptions_enabled', false)
            ->assertJsonPath('data.subscriptions_status', 'none')
            ->assertJsonPath('data.subscriptions_count', 1);
        $this->assertSame(1, EventSubscription::count());
    }

    // ── Migration ───────────────────────────────────────────────────────

    // Les événements existants n'acceptent pas d'inscriptions, sauf ceux qui ont déjà des inscrits (ancienne route)
    public function test_the_migration_keeps_the_existing_subscribers(): void
    {
        $withSubscribers = Event::factory()->create();
        $withoutSubscribers = Event::factory()->create();
        EventSubscription::create([
            'user_id'       => $this->member('Rakoto', 'Fara', null)->id,
            'event_id'      => $withSubscribers->id,
            'subscribed_at' => now(),
        ]);
        $migration = require database_path(self::MIGRATION);
        // La migration des détails d'une inscription (KAN-119) s'appuie sur cette table : défaite d'abord
        (require database_path('migrations/2026_12_05_200002_add_details_to_event_subscriptions_table.php'))->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('events', 'subscriptions_enabled'));

        $migration->up();
        (require database_path('migrations/2026_12_05_200002_add_details_to_event_subscriptions_table.php'))->up();

        $this->assertTrue(Schema::hasColumns('events', ['subscriptions_enabled', 'subscriptions_open_at', 'subscriptions_close_at',]));
        $this->assertTrue((bool) DB::table('events')->where('id', $withSubscribers->id)->value('subscriptions_enabled'));
        $this->assertFalse((bool) DB::table('events')->where('id', $withoutSubscribers->id)->value('subscriptions_enabled'));
        $this->assertTrue(Schema::hasColumns('event_subscriptions', ['reason', 'message', 'cancelled_at', 'cancellation_message',]));
        $this->assertTrue(Schema::hasTable('event_subscription_guests'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function create(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/events', [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Repetition),
            'name'          => 'Répétition',
            'date_start'    => '2026-12-10 17:00',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function update(Event $event, array $overrides = []): TestResponse
    {
        return $this->putJson("/api/events/{$event->uuid}", [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Repetition),
            'name'          => 'Répétition',
            'date_start'    => '2026-12-10 17:00',
            ...$overrides,
        ]);
    }
}
