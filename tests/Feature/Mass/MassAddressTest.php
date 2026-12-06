<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\User;
use App\Repositories\MassRepository;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Adresses des messes (KAN-105) : une messe est désignée par son UUID dans toutes les routes `/api/masses/{mass}`, plus par
// son numéro. Le rôle est contrôlé avant que la messe soit cherchée : 403 avant tout 404, comme avant
class MassAddressTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private const string UNKNOWN_UUID = '0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d';

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        // La liste « À venir » part du jour de la chorale : figé avant les messes du test
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // Une nouvelle messe reçoit un UUID, renvoyé avec elle (création et liste)
    public function test_a_new_mass_gets_a_uuid(): void
    {
        Sanctum::actingAs($this->member);

        $uuid = $this->postJson('/api/masses', [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated()->json('data.uuid');

        $this->assertMatchesRegularExpression(self::UUID, $uuid);
        $this->assertSame($uuid, Mass::query()->latest('id')->value('uuid'));
        $this->getJson('/api/masses')
            ->assertJsonPath('data.0.uuid', $this->mass->uuid)
            ->assertJsonPath('data.1.uuid', $uuid);
    }

    // Les routes désignent la messe par son UUID, en minuscules ou en majuscules ; son numéro ne mène plus nulle part
    public function test_mass_routes_use_the_uuid(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/masses/{$this->mass->uuid}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.uuid', $this->mass->uuid);
        $this->getJson('/api/masses/'.strtoupper($this->mass->uuid))->assertOk()->assertJsonPath('data.id', $this->mass->id);
        $this->getJson("/api/masses/{$this->mass->uuid}/program")->assertOk()->assertJsonPath('data.uuid', $this->mass->uuid);
        $this->getJson("/api/masses/{$this->mass->id}")->assertNotFound();
        $this->getJson("/api/masses/{$this->mass->id}/program")->assertNotFound();
        $this->getJson("/api/masses/{$this->mass->uuid}x")->assertNotFound();
    }

    // UUID bien formé mais inconnu : 404 pour un membre, 403 pour un compte sans rôle (le rôle passe avant)
    public function test_an_unknown_uuid_is_not_found_after_the_role_check(): void
    {
        Sanctum::actingAs($this->member);
        $this->getJson('/api/masses/'.self::UNKNOWN_UUID)->assertNotFound();
        $this->putJson('/api/masses/'.self::UNKNOWN_UUID.'/status', ['status' => 'ready',])->assertNotFound();
        $this->deleteJson('/api/masses/'.self::UNKNOWN_UUID)->assertNotFound();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/masses/'.self::UNKNOWN_UUID)->assertForbidden();
        $this->putJson('/api/masses/'.self::UNKNOWN_UUID.'/status', ['status' => 'ready',])->assertForbidden();
    }

    // Toutes les routes qui nomment `{mass}`, lues dans le routeur : une route future y entre d'elle-même. Avec un corps valide
    // pour chacune, la traduction de l'UUID donne 0 pour une messe inconnue, et chaque action doit répondre 404 (revues de la
    // PR : une action qui ne lirait pas la messe travaillerait sur 0). Une route qui exigerait d'autres champs répondrait 422 :
    // le message nomme la route, dont il faut alors compléter le corps
    public function test_every_mass_route_answers_404_for_an_unknown_uuid(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $song = $this->createSong('Venez, divin Messie', [[SectionType::Verse,],]);
        $part = $this->part($this->mass, 'Chant d\'entrée');
        $body = [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
            'song_id'         => $song->id,
            'items'           => [],
            'member_ids'      => [],
            'status'          => 'ready',
            // Éléments d'une messe (KAN-107)
            'label'           => 'Annonces',
            'kind'            => 'annonce',
            'allows_song'     => false,
            'allows_text'     => true,
            'text'            => 'Quête pour les missions.',
            'part_ids'        => [$part->id,],
            // Contenu d'une diapositive (KAN-125), et sa place (KAN-126)
            'objects'         => [],
            'after'           => null,
        ];
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => str_contains($route->uri(), '{mass}'));
        $calls = 0;

        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD',]) as $method) {
                // `{slide}` (diapositives, KAN-124) et `{image}` (leurs images, KAN-127) : un UUID quelconque, la messe inconnue
                // répond d'abord
                $uri = '/'.str_replace(
                    ['{mass}', '{part}', '{slide}', '{image}',],
                    [self::UNKNOWN_UUID, (string) $part->id, self::UNKNOWN_UUID, self::UNKNOWN_UUID,],
                    $route->uri(),
                );
                $status = $this->json($method, $uri, $body)->status();

                $this->assertSame(404, $status, "{$method} {$uri} répond {$status} au lieu de 404.");
                $calls++;
            }
        }

        // Les onze routes de KAN-105 et les quatre des éléments (KAN-107), au moins
        $this->assertGreaterThanOrEqual(15, $calls);
    }

    // Une copie (KAN-24) a sa propre adresse
    public function test_a_copy_gets_its_own_uuid(): void
    {
        Sanctum::actingAs($this->member);

        $uuid = $this->postJson("/api/masses/{$this->mass->uuid}/duplicate", [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated()->json('data.uuid');

        $this->assertMatchesRegularExpression(self::UUID, $uuid);
        $this->assertNotSame($this->mass->uuid, $uuid);
        $this->getJson("/api/masses/{$uuid}")->assertOk()->assertJsonPath('data.liturgical_name', '2e dimanche de l\'Avent');
    }

    // La traduction de `{mass}` ne cherche jamais une valeur qui n'est pas un UUID : sous PostgreSQL, la comparaison avec la
    // colonne `uuid` finirait en erreur 500 (revue de la PR : une route future sans la contrainte de forme du groupe)
    public function test_a_value_that_is_not_a_uuid_is_never_looked_up(): void
    {
        DB::enableQueryLog();

        $this->assertNull(app(MassRepository::class)->idForUuid('42'));
        $this->assertNull(app(MassRepository::class)->idForUuid('pas-un-uuid'));
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($this->mass->id, app(MassRepository::class)->idForUuid(strtoupper($this->mass->uuid)));
        DB::disableQueryLog();
    }

    // L'UUID est unique en base
    public function test_the_uuid_is_unique(): void
    {
        $other = $this->createMass($this->member, '2026-12-06');

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('masses')->where('id', $other->id)->update(['uuid' => $this->mass->uuid,]);
    }

    // Migration : chaque messe existante reçoit un UUID, différent des autres ; le retour arrière retire la colonne
    public function test_the_migration_gives_existing_masses_a_uuid(): void
    {
        $migration = $this->uuidMigration();
        $migration->down();
        $ids = collect(['2026-11-01', '2026-11-08', '2026-11-15',])->map(fn (string $date) => DB::table('masses')->insertGetId([
            'date'       => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $migration->up();

        $uuids = DB::table('masses')->whereIn('id', $ids->push($this->mass->id))->pluck('uuid');
        $this->assertCount(4, $uuids->filter(fn (?string $uuid) => $uuid !== null && preg_match(self::UUID, $uuid) === 1));
        $this->assertCount(4, $uuids->unique());
        $this->assertTrue(Str::isUuid($uuids->first()));
    }

    private function uuidMigration(): Migration
    {
        return require database_path('migrations/2026_12_02_000010_add_uuid_to_masses_table.php');
    }
}
