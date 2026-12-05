<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Place;
use App\Models\User;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Création d'un événement (KAN-12, formulaire « Nouvel événement » ; type et lieu de la liste, fin, responsable et UUID
 * depuis KAN-117) : `POST /api/events`, avec le droit « gérer les événements ». La réponse est la fiche de l'événement.
 */
class CreateEventTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Horloge figée avant les dates des requêtes (5 décembre 2026 à 17 h, heure de la chorale) : le statut attendu reste
        // « upcoming » quel que soit le jour où la suite tourne
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
    }

    public function test_the_bureau_creates_an_event_and_gets_its_detail(): void
    {
        $bureau = $this->userWithRole(RoleName::Bureau);
        Sanctum::actingAs($bureau);
        $place = Place::create(['name' => 'Salle paroissiale',]);

        $response = $this->postJson('/api/events', $this->payload(['place_id' => $place->id,]))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Répétition')
            ->assertJsonPath('data.type.code', 'repetition')
            ->assertJsonPath('data.place.name', 'Salle paroissiale')
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.manager.id', $bureau->id)
            ->assertJsonPath('data.can.update', true);

        $event = Event::sole();
        $this->assertTrue(Str::isUuid($event->uuid));
        $response->assertJsonPath('data.uuid', $event->uuid);
        $this->assertSame('Répétition', $event->name);
        $this->assertSame(EventFactory::typeId(EventTypeCode::Repetition), $event->event_type_id);
        $this->assertSame($place->id, $event->place_id);
        $this->assertSame($bureau->id, $event->manager_id);
        $this->assertNull($event->attendances_recorded_at);
        $this->assertNull($event->cancelled_at);
    }

    public function test_an_admin_creates_an_event(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->postJson('/api/events', $this->payload(['event_type_id' => EventFactory::typeId(EventTypeCode::Mass), 'name' => 'Messe',]))
            ->assertCreated()
            ->assertJsonPath('data.type.code', 'messe');
    }

    public function test_every_visible_type_is_accepted_even_an_added_one(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $added = EventType::create(['name' => 'Sortie', 'color' => '#123456', 'position' => 6,]);

        foreach ([...array_map(fn (EventTypeCode $code) => EventFactory::typeId($code), EventTypeCode::cases()), $added->id,] as $typeId) {
            $this->postJson('/api/events', $this->payload(['event_type_id' => $typeId,]))
                ->assertCreated()
                ->assertJsonPath('data.type.id', $typeId);
        }

        $this->assertSame(6, Event::count());
    }

    public function test_a_hidden_type_is_refused_for_a_new_event(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $concert = EventType::query()->where('code', EventTypeCode::Concert->value)->sole();
        $concert->update(['hidden' => true,]);

        $this->postJson('/api/events', $this->payload(['event_type_id' => $concert->id,]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event_type_id' => 'Ce type d\'événement n\'existe pas ou a été masqué.',]);
        $this->assertSame(0, Event::count());
    }

    public function test_the_end_and_the_place_are_optional(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['place_id' => null, 'date_end' => null,]))
            ->assertCreated()
            ->assertJsonPath('data.place', null)
            ->assertJsonPath('data.date_end', null);
        $payload = $this->payload();
        unset($payload['place_id'], $payload['date_end']);
        $this->postJson('/api/events', $payload)->assertCreated();

        $this->assertSame(2, Event::whereNull('place_id')->whereNull('date_end')->count());
    }

    // Sans `manager_id`, le responsable est le créateur ; `manager_id: null` crée un événement sans responsable
    public function test_the_manager_defaults_to_the_creator_and_can_be_another_member_or_nobody(): void
    {
        $bureau = $this->userWithRole(RoleName::Bureau);
        $member = $this->member('Rabe', 'Mialy', null, UserStatus::Pending);
        Sanctum::actingAs($bureau);

        $payload = $this->payload();
        unset($payload['manager_id']);
        $this->postJson('/api/events', $payload)->assertCreated()->assertJsonPath('data.manager.id', $bureau->id);
        $this->postJson('/api/events', $this->payload(['manager_id' => $member->id,]))
            ->assertCreated()
            ->assertJsonPath('data.manager', [
                'id'         => $member->id,
                'uuid'       => $member->uuid,
                'first_name' => 'Mialy',
                'last_name'  => 'Rabe',
            ]);
        $this->postJson('/api/events', $this->payload(['manager_id' => null,]))->assertCreated()->assertJsonPath('data.manager', null);

        $this->assertSame([$bureau->id, $member->id, null,], Event::orderBy('id')->pluck('manager_id')->all());
    }

    // Le compte administrateur originel n'est pas un choriste : il ne devient pas responsable de ce qu'il crée
    public function test_the_original_admin_account_is_not_the_default_manager(): void
    {
        config()->set('kantica.super_admin.mail', 'technique@kantica.test');
        $technical = User::factory()->create(['mail' => 'technique@kantica.test',]);
        $technical->assignRole(RoleName::Admin->value);
        Sanctum::actingAs($technical);

        $payload = $this->payload();
        unset($payload['manager_id']);
        $this->postJson('/api/events', $payload)->assertCreated()->assertJsonPath('data.manager', null);
        $this->postJson('/api/events', $this->payload(['manager_id' => $technical->id,]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manager_id' => 'Le responsable doit être un membre de la chorale.',]);
        // Le formulaire le sait par `GET /api/me` et ne le propose pas en responsable
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.choir_member', false);
    }

    // Tout autre compte qui se connecte est un choriste, en attente compris (il est dans la liste de saisie des présences)
    public function test_the_current_user_says_whether_it_is_a_choir_member(): void
    {
        config()->set('kantica.super_admin.mail', 'technique@kantica.test');

        foreach ([$this->userWithRole(RoleName::Admin), $this->userWithRole(RoleName::Member),] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/me')->assertOk()->assertJsonPath('data.choir_member', true);
        }

        Sanctum::actingAs(User::factory()->create(['status' => UserStatus::Pending->value,]));
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.choir_member', true);
    }

    public function test_a_member_or_an_account_without_role_cannot_create_an_event(): void
    {
        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/events', $this->payload())->assertForbidden();
        }

        $this->assertSame(0, Event::count());
    }

    public function test_the_right_is_checked_before_the_payload(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->postJson('/api/events', [])->assertForbidden();
    }

    public function test_a_guest_cannot_create_an_event(): void
    {
        $this->postJson('/api/events', $this->payload())->assertUnauthorized();

        $this->assertSame(0, Event::count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_an_invalid_payload_is_refused(array $payload, string $errorKey): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload($payload))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey,]);

        $this->assertSame(0, Event::count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'type absent'            => [['event_type_id' => null,], 'event_type_id',],
            'type inconnu'           => [['event_type_id' => 99999,], 'event_type_id',],
            'ancien code du type'    => [['event_type_id' => 'messe',], 'event_type_id',],
            'type trop grand'        => [['event_type_id' => '99999999999999999999',], 'event_type_id',],
            'type en tableau'        => [['event_type_id' => [1,],], 'event_type_id',],
            'intitulé absent'        => [['name' => null,], 'name',],
            'intitulé vide'          => [['name' => '',], 'name',],
            'intitulé trop long'     => [['name' => str_repeat('a', 256),], 'name',],
            'date de début absente'  => [['date_start' => null,], 'date_start',],
            'date de début invalide' => [['date_start' => 'bientôt',], 'date_start',],
            'fin avant le début'     => [['date_end' => '2026-12-05 10:00:00',], 'date_end',],
            'fin égale au début'     => [['date_end' => '2026-12-05 17:00:00',], 'date_end',],
            'lieu inconnu'           => [['place_id' => 99999,], 'place_id',],
            'lieu en texte'          => [['place_id' => 'Salle paroissiale',], 'place_id',],
            'responsable inconnu'    => [['manager_id' => 99999,], 'manager_id',],
        ];
    }

    public function test_the_messages_are_in_french(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['event_type_id' => null, 'name' => null, 'date_end' => '2026-12-04 10:00', 'place_id' => 99999,]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'event_type_id' => 'Le type de l\'événement est obligatoire.',
                'name'          => 'L\'intitulé de l\'événement est obligatoire.',
                'date_end'      => 'La fin de l\'événement doit être après son début.',
                'place_id'      => 'Ce lieu n\'existe pas : choisissez-en un dans la liste.',
            ]);
    }

    // La fin et le début sont comparés comme ils seront enregistrés, à l'heure de la chorale pour une date sans décalage, et
    // non comme deux textes (revue de la PR) : 18:00 à Antananarivo (15:00 UTC) tombe avant 16:00 UTC, et après 14:00 UTC
    public function test_the_end_is_compared_to_the_start_as_they_are_saved(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-10T16:00:00Z', 'date_end' => '2026-12-10 18:00',]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_end' => 'La fin de l\'événement doit être après son début.',]);
        $this->assertSame(0, Event::count());

        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-10 18:00', 'date_end' => '2026-12-10T17:00:00Z',]))
            ->assertCreated()
            ->assertJsonPath('data.date_start', '2026-12-10T15:00:00+00:00')
            ->assertJsonPath('data.date_end', '2026-12-10T17:00:00+00:00');
    }

    // Le front envoie la date et l'heure saisies : sans décalage, elles se lisent à l'heure de la chorale (UTC+3), et la
    // base garde l'heure UTC comme partout ailleurs. « Les présences se saisissent à partir du jour de l'événement » en dépend
    public function test_a_date_without_offset_is_read_in_the_choir_timezone(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-05 17:00:00', 'date_end' => '2026-12-05 19:00:00',]))
            ->assertCreated()
            ->assertJsonPath('data.date_start', '2026-12-05T14:00:00+00:00')
            ->assertJsonPath('data.date_end', '2026-12-05T16:00:00+00:00');

        $this->assertSame('2026-12-05 14:00:00', DB::table('events')->value('date_start'));
    }

    public function test_a_date_with_an_offset_keeps_it(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-05T17:00:00+03:00',]))->assertCreated();
        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-05T17:00:00Z',]))->assertCreated();

        $this->assertEquals(
            ['2026-12-05 14:00:00', '2026-12-05 17:00:00',],
            DB::table('events')->orderBy('id')->pluck('date_start')->all(),
        );
    }

    public function test_the_timezone_of_the_choir_is_configurable(): void
    {
        config()->set('kantica.timezone', 'UTC');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload(['date_start' => '2026-12-05 17:00:00',]))->assertCreated();

        $this->assertSame('2026-12-05 17:00:00', DB::table('events')->value('date_start'));
    }

    // La saisie des présences et l'annulation ont leurs propres routes : le formulaire ne les pose pas
    public function test_the_attendances_recorded_at_and_the_cancellation_cannot_be_set_at_creation(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/events', $this->payload([
            'attendances_recorded_at' => '2026-12-05 10:00:00',
            'cancelled_at'            => '2026-12-05 10:00:00',
            'uuid'                    => '9b2d5b8e-1c3f-4d5a-8e6f-000000000001',
        ]))->assertCreated();

        $event = Event::sole();
        $this->assertNull($event->attendances_recorded_at);
        $this->assertNull($event->cancelled_at);
        $this->assertNotSame('9b2d5b8e-1c3f-4d5a-8e6f-000000000001', $event->uuid);
    }

    // Comme le défaut de l'ancienne colonne `type` : un événement créé sans type est un « Événement particulier »
    public function test_an_event_created_without_type_in_code_is_a_particular_event(): void
    {
        $event = Event::create(['name' => 'Ancien', 'date_start' => '2026-10-24 17:00:00',]);

        $this->assertSame(EventTypeCode::Other, $event->type->code);
        $this->assertSame('Événement particulier', $event->type->name);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Repetition),
            'name'          => 'Répétition',
            'date_start'    => '2026-12-05 17:00:00',
            'date_end'      => null,
            'place_id'      => null,
            ...$overrides,
        ];
    }
}
