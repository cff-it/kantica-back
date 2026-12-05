<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Place;
use App\Models\User;
use App\Repositories\PlaceRepository;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * « Modifier l'événement » (KAN-117) : `PUT /api/events/{uuid}`, l'événement complet, avec le droit « gérer les
 * événements ». Un champ facultatif absent ou vide est effacé ; la réponse est la fiche à jour.
 */
class UpdateEventTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $bureau;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->bureau = $this->userWithRole(RoleName::Bureau);
        Sanctum::actingAs($this->bureau);
    }

    public function test_the_bureau_changes_every_field(): void
    {
        $manager = $this->member('Rabe', 'Mialy', null);
        $place = Place::create(['name' => 'Cathédrale d\'Andohalo',]);
        $event = Event::factory()->at('Salle paroissiale')->startingAt('2026-12-10 14:00:00')->create();

        $this->putJson("/api/events/{$event->uuid}", [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Concert),
            'name'          => 'Concert de Noël',
            'date_start'    => '2026-12-20 17:00',
            'date_end'      => '2026-12-20 20:00',
            'place_id'      => $place->id,
            'manager_id'    => $manager->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.uuid', $event->uuid)
            ->assertJsonPath('data.name', 'Concert de Noël')
            ->assertJsonPath('data.type.code', 'concert')
            ->assertJsonPath('data.date_start', '2026-12-20T14:00:00+00:00')
            ->assertJsonPath('data.date_end', '2026-12-20T17:00:00+00:00')
            ->assertJsonPath('data.place.name', 'Cathédrale d\'Andohalo')
            ->assertJsonPath('data.manager.id', $manager->id)
            ->assertJsonPath('data.can.update', true);

        $event->refresh();
        $this->assertSame(EventFactory::typeId(EventTypeCode::Concert), $event->event_type_id);
        $this->assertSame($place->id, $event->place_id);
        $this->assertSame($manager->id, $event->manager_id);
    }

    // La modification est complète : la fin, le lieu et le responsable absents sont effacés (le responsable n'est pas
    // remplacé par celui qui modifie)
    public function test_an_optional_field_left_out_is_erased(): void
    {
        $manager = $this->member('Rabe', 'Mialy', null);
        $event = Event::factory()->at('Salle paroissiale')->startingAt('2026-12-10 14:00:00')->create([
            'date_end'   => '2026-12-10 16:00:00',
            'manager_id' => $manager->id,
        ]);

        $this->putJson("/api/events/{$event->uuid}", $this->payload())
            ->assertOk()
            ->assertJsonPath('data.place', null)
            ->assertJsonPath('data.date_end', null)
            ->assertJsonPath('data.manager', null);

        $event->refresh();
        $this->assertNull($event->place_id);
        $this->assertNull($event->date_end);
        $this->assertNull($event->manager_id);
        $this->assertSame(1, Place::count());
    }

    // Un type masqué depuis reste accepté pour l'événement qui le porte ; un autre type masqué est refusé
    public function test_a_hidden_type_is_kept_but_not_chosen(): void
    {
        $outing = EventType::create(['name' => 'Sortie', 'color' => '#123456', 'position' => 6,]);
        $event = Event::factory()->startingAt('2026-12-10 14:00:00')->create(['event_type_id' => $outing->id,]);
        $other = Event::factory()->startingAt('2026-12-12 14:00:00')->create();
        $outing->update(['hidden' => true,]);

        $this->putJson("/api/events/{$event->uuid}", $this->payload(['event_type_id' => $outing->id, 'name' => 'Sortie',]))
            ->assertOk()
            ->assertJsonPath('data.type.hidden', true);
        $this->putJson("/api/events/{$other->uuid}", $this->payload(['event_type_id' => $outing->id,]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event_type_id' => 'Ce type d\'événement n\'existe pas ou a été masqué.',]);
    }

    // Les présences saisies et l'annulation ont leurs propres routes : la modification ne les touche pas
    public function test_the_update_keeps_the_recording_and_the_cancellation(): void
    {
        $event = Event::factory()
            ->startingAt('2026-11-28 14:00:00')
            ->recorded('2026-11-28 18:00:00')
            ->cancelled('2026-11-27 08:00:00')
            ->create();

        $this->putJson("/api/events/{$event->uuid}", $this->payload([
            'date_start'              => '2026-11-28 17:00',
            'attendances_recorded_at' => null,
            'cancelled_at'            => null,
        ]))->assertOk()->assertJsonPath('data.status', 'cancelled');

        $event->refresh();
        $this->assertSame('2026-11-28 18:00:00', $event->attendances_recorded_at->toDateTimeString());
        $this->assertSame('2026-11-27 08:00:00', $event->cancelled_at->toDateTimeString());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_an_invalid_payload_is_refused(array $payload, string $errorKey): void
    {
        $event = Event::factory()->startingAt('2026-12-10 14:00:00')->create(['name' => 'Répétition',]);

        $this->putJson("/api/events/{$event->uuid}", $this->payload($payload))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey,]);

        $this->assertSame('Répétition', $event->fresh()->name);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'type absent'         => [['event_type_id' => null,], 'event_type_id',],
            'intitulé vide'       => [['name' => '',], 'name',],
            'fin avant le début'  => [['date_end' => '2026-12-10 08:00',], 'date_end',],
            'lieu inconnu'        => [['place_id' => 99999,], 'place_id',],
            'responsable inconnu' => [['manager_id' => 99999,], 'manager_id',],
        ];
    }

    // L'événement est lu avant la validation : inconnu, 404 même avec un corps invalide
    public function test_an_unknown_event_is_not_found_before_the_validation(): void
    {
        $this->putJson('/api/events/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d', [])->assertNotFound();
    }

    public function test_a_member_or_an_account_without_role_cannot_change_an_event(): void
    {
        $event = Event::factory()->create(['name' => 'Répétition',]);

        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/events/{$event->uuid}", $this->payload(['name' => 'Autre',]))->assertForbidden();
        }

        $this->assertSame('Répétition', $event->fresh()->name);
    }

    // Un lieu supprimé entre la validation et l'écriture de l'événement : 422 sur `place_id`, plutôt qu'une erreur 500 sur
    // la clé étrangère
    public function test_a_place_deleted_before_the_save_is_refused(): void
    {
        $place = Place::create(['name' => 'Salle paroissiale',]);
        $id = $place->id;
        $place->delete();

        try {
            DB::transaction(fn () => app(PlaceRepository::class)->lockForEvent($id));
            $this->fail('Le lieu disparu aurait dû être refusé.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['place_id' => ['Ce lieu vient d\'être supprimé : choisissez-en un autre.',],],
                $exception->errors(),
            );
        }
    }

    // Sous PostgreSQL, la modification verrouille l'événement, et la création comme la modification verrouillent son lieu en
    // lecture : la suppression simultanée du lieu (verrou exclusif) passe avant ou après
    public function test_the_event_and_its_place_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $place = Place::create(['name' => 'Salle paroissiale',]);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $locked = function (string $table, string $lock) use (&$queries): bool {
            return array_filter($queries, fn (string $sql) => str_contains($sql, "from \"{$table}\"") && str_contains($sql, $lock)) !== [];
        };

        $uuid = $this->postJson('/api/events', $this->payload(['place_id' => $place->id,]))->assertCreated()->json('data.uuid');
        $this->assertTrue($locked('places', 'for share'));

        $queries = [];
        $this->putJson("/api/events/{$uuid}", $this->payload(['place_id' => $place->id,]))->assertOk();
        $this->assertTrue($locked('events', 'for update'));
        $this->assertTrue($locked('places', 'for share'));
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
            'date_start'    => '2026-12-10 17:00',
            ...$overrides,
        ];
    }
}
