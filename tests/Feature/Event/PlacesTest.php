<?php

namespace Tests\Feature\Event;

use App\Actions\Event\SavePlaceAction;
use App\DTOs\Event\PlaceDTO;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\Place;
use App\Models\User;
use App\Repositories\PlaceRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Lieux des événements (KAN-117, « Réglages des événements ») : `GET /api/places` pour tout membre ; `POST`, `PUT` et
 * `DELETE /api/places/{id}` avec le droit « gérer les événements ». Nom unique sans casse ni accents, adresse et
 * coordonnées GPS facultatives (toujours ensemble) ; un lieu qui sert à un événement ne se supprime pas.
 */
class PlacesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Par nom sans casse ni accents, chacun avec le nombre de ses événements
    public function test_the_places_are_listed_by_name_with_their_events_count(): void
    {
        $salle = Place::create(['name' => 'salle paroissiale',]);
        $eglise = Place::create(['name' => 'Église Saint-Joseph', 'address' => 'Faravohitra, Antananarivo',]);
        $cathedrale = Place::create([
            'name'      => 'Cathédrale d\'Andohalo',
            'address'   => 'Andohalo, Antananarivo',
            'latitude'  => -18.9137,
            'longitude' => 47.5297,
        ]);
        Event::factory()->count(2)->create(['place_id' => $salle->id,]);
        Event::factory()->create(['place_id' => $cathedrale->id,]);
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson('/api/places')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $cathedrale->id, 'name' => 'Cathédrale d\'Andohalo', 'address' => 'Andohalo, Antananarivo', 'latitude' => -18.9137, 'longitude' => 47.5297, 'events_count' => 1,],
                ['id' => $eglise->id, 'name' => 'Église Saint-Joseph', 'address' => 'Faravohitra, Antananarivo', 'latitude' => null, 'longitude' => null, 'events_count' => 0,],
                ['id' => $salle->id, 'name' => 'salle paroissiale', 'address' => null, 'latitude' => null, 'longitude' => null, 'events_count' => 2,],
            ],]);
    }

    public function test_every_role_reads_the_places_but_not_an_account_without_role(): void
    {
        Place::create(['name' => 'Salle paroissiale',]);

        foreach ([RoleName::Member, RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));

            $this->getJson('/api/places')->assertOk()->assertJsonCount(1, 'data');
        }

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/places')->assertForbidden();
    }

    public function test_a_guest_is_refused(): void
    {
        $this->getJson('/api/places')->assertUnauthorized();
        $this->postJson('/api/places', ['name' => 'Salle paroissiale',])->assertUnauthorized();
    }

    // Coordonnées gardées à six décimales (une dizaine de centimètres)
    public function test_the_bureau_adds_a_place_with_its_address_and_coordinates(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->postJson('/api/places', [
            'name'      => '  Cathédrale d\'Andohalo  ',
            'address'   => 'Andohalo, Antananarivo',
            'latitude'  => '-18.91370049',
            'longitude' => 47.53613456,
        ])->assertCreated();

        $place = Place::sole();
        $response->assertExactJson(['data' => [
            'id'           => $place->id,
            'name'         => 'Cathédrale d\'Andohalo',
            'address'      => 'Andohalo, Antananarivo',
            'latitude'     => -18.9137,
            'longitude'    => 47.536135,
            'events_count' => 0,
        ],]);
        $this->assertSame(-18.9137, $place->latitude);
        $this->assertSame(47.536135, $place->longitude);
    }

    public function test_a_place_needs_only_a_name(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/places', ['name' => 'Salle paroissiale', 'address' => '', 'latitude' => null, 'longitude' => null,])
            ->assertCreated()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);
    }

    // La modification est complète : adresse et coordonnées absentes sont effacées ; les événements gardent le lieu, sous son
    // nouveau nom
    public function test_the_bureau_changes_a_place_and_its_events_follow(): void
    {
        $place = Place::create(['name' => 'Salle paroissiale', 'address' => 'Faravohitra', 'latitude' => -18.9, 'longitude' => 47.5,]);
        $event = Event::factory()->create(['place_id' => $place->id,]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/places/{$place->id}", ['name' => 'Salle Saint-Pierre',])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id'           => $place->id,
                'name'         => 'Salle Saint-Pierre',
                'address'      => null,
                'latitude'     => null,
                'longitude'    => null,
                'events_count' => 1,
            ],]);

        $this->getJson("/api/events/{$event->uuid}")->assertOk()->assertJsonPath('data.place.name', 'Salle Saint-Pierre');
    }

    // Sans casse ni accents : « salle PAROISSIALE » et « Cathedrale d'andohalo » sont pris ; un lieu garde son nom sous une autre
    // casse
    public function test_two_places_cannot_have_the_same_name(): void
    {
        $salle = Place::create(['name' => 'Salle paroissiale',]);
        Place::create(['name' => 'Cathédrale d\'Andohalo',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/places', ['name' => 'salle PAROISSIALE',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce lieu existe déjà.',]);
        $this->putJson("/api/places/{$salle->id}", ['name' => 'Cathedrale d\'andohalo',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce lieu existe déjà.',]);
        $this->putJson("/api/places/{$salle->id}", ['name' => 'Salle Paroissiale',])->assertOk();

        $this->assertSame('Salle Paroissiale', $salle->fresh()->name);
        $this->assertSame(2, Place::count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_an_invalid_place_is_refused(array $payload, string $errorKey, string $message): void
    {
        $place = Place::create(['name' => 'Salle paroissiale',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $payload = ['name' => 'Cathédrale d\'Andohalo', ...$payload,];

        $this->postJson('/api/places', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
        $this->putJson("/api/places/{$place->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);

        $this->assertSame(1, Place::count());
        $this->assertSame('Salle paroissiale', $place->fresh()->name);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'nom absent'            => [['name' => '',], 'name', 'Le nom du lieu est obligatoire.',],
            'nom en liste'          => [['name' => ['Salle',],], 'name', 'Le nom du lieu doit être un texte.',],
            'nom trop long'         => [['name' => str_repeat('a', 101),], 'name', 'Le nom du lieu ne peut pas dépasser 100 caractères.',],
            'adresse trop longue'   => [['address' => str_repeat('a', 256),], 'address', 'L\'adresse ne peut pas dépasser 255 caractères.',],
            'latitude seule'        => [['latitude' => -18.9,], 'longitude', 'Donnez la longitude avec la latitude.',],
            'longitude seule'       => [['longitude' => 47.5,], 'latitude', 'Donnez la latitude avec la longitude.',],
            'latitude en texte'     => [['latitude' => 'nord', 'longitude' => 47.5,], 'latitude', 'La latitude doit être un nombre.',],
            'latitude trop grande'  => [['latitude' => 90.5, 'longitude' => 47.5,], 'latitude', 'La latitude doit être comprise entre -90 et 90.',],
            'longitude trop petite' => [['latitude' => -18.9, 'longitude' => -180.5,], 'longitude', 'La longitude doit être comprise entre -180 et 180.',],
        ];
    }

    public function test_an_unused_place_is_deleted(): void
    {
        $place = Place::create(['name' => 'Salle paroissiale',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->deleteJson("/api/places/{$place->id}")->assertNoContent();

        $this->assertSame(0, Place::count());
    }

    // Un lieu qui sert à un événement, même passé ou annulé, ne se supprime pas
    public function test_a_place_used_by_an_event_is_not_deleted(): void
    {
        $place = Place::create(['name' => 'Salle paroissiale',]);
        Event::factory()->startingAt('2025-03-01 14:00:00')->cancelled()->create(['place_id' => $place->id,]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->deleteJson("/api/places/{$place->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['place' => 'Ce lieu sert à des événements : il ne se supprime pas.',]);

        $this->assertSame(1, Place::count());
    }

    // Lieu inconnu : 404, avant la validation ; une adresse qui n'est pas un numéro de 18 chiffres au plus aussi
    public function test_an_unknown_place_is_not_found(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/places/99999', [])->assertNotFound();
        $this->deleteJson('/api/places/99999')->assertNotFound();
        $this->putJson('/api/places/abc', ['name' => 'Salle',])->assertNotFound();
        $this->deleteJson('/api/places/9999999999999999999')->assertNotFound();
    }

    // Écriture : droit « gérer les événements » (le bureau au départ), vérifié avant le lieu (403 avant 404)
    public function test_only_the_right_to_manage_events_writes_the_places(): void
    {
        $place = Place::create(['name' => 'Salle paroissiale',]);

        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/places', ['name' => 'Cathédrale d\'Andohalo',])->assertForbidden();
            $this->putJson("/api/places/{$place->id}", ['name' => 'Salle Saint-Pierre',])->assertForbidden();
            $this->putJson('/api/places/99999', [])->assertForbidden();
            $this->deleteJson("/api/places/{$place->id}")->assertForbidden();
        }

        $this->assertSame(['Salle paroissiale',], Place::pluck('name')->all());

        $member = $this->userWithRole(RoleName::Member);
        Role::findByName(RoleName::Member->value, 'web')->givePermissionTo(PermissionName::ManageEvents->value);
        Sanctum::actingAs($member);
        $this->postJson('/api/places', ['name' => 'Cathédrale d\'Andohalo',])->assertCreated();
    }

    // Deux ajouts simultanés du même nom passent la validation : l'index unique refuse le second, rendu en 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        Place::create(['name' => 'Salle paroissiale',]);

        try {
            app(SavePlaceAction::class)(new PlaceDTO(id: null, name: 'Salle paroissiale', address: null, latitude: null, longitude: null));
            $this->fail('Le doublon aurait dû être refusé.');
        } catch (ValidationException $exception) {
            $this->assertSame(['name' => ['Ce lieu existe déjà.',],], $exception->errors());
        }

        $this->assertSame(1, Place::count());
    }

    #[DataProvider('uniqueViolations')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $violation = new UniqueConstraintViolationException('pgsql', 'insert into "places" ("name") values (?)', [], new Exception($message));

        $this->assertSame($expected, app(PlaceRepository::class)->isNameViolation($violation));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function uniqueViolations(): array
    {
        return [
            'index du nom (PostgreSQL)' => ['ERROR: duplicate key value violates unique constraint "places_name_unique"', true,],
            'colonne du nom (SQLite)'   => ['UNIQUE constraint failed: places.name', true,],
            'clé primaire'              => ['ERROR: duplicate key value violates unique constraint "places_pkey"', false,],
        ];
    }

    // Sous PostgreSQL, modification et suppression verrouillent le lieu ; la suppression le fait avant de chercher ses
    // événements (un événement qui s'y rattache en même temps verrouille le lieu en partage : l'un attend l'autre)
    public function test_the_place_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $place = Place::create(['name' => 'Salle paroissiale',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $first = function (string $table, ?string $lock = null) use (&$queries): ?int {
            return array_key_first(array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, "from \"{$table}\"") && ($lock === null || str_contains($sql, $lock)),
            ));
        };

        $this->putJson("/api/places/{$place->id}", ['name' => 'Salle Saint-Pierre',])->assertOk();
        $this->assertNotNull($first('places', 'for update'));

        $queries = [];
        $this->deleteJson("/api/places/{$place->id}")->assertNoContent();
        $this->assertNotNull($first('places', 'for update'));
        $this->assertNotNull($first('events'));
        $this->assertLessThan($first('events'), $first('places', 'for update'));
    }
}
