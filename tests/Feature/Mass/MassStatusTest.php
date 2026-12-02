<?php

namespace Tests\Feature\Mass;

use App\Enums\MassStatus;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// PUT /api/masses/{mass}/status (KAN-110) : le programme d'une messe est un brouillon, prêt, ou terminé (prêt et date passée,
// calculé) ; un brouillon n'est pas lisible par son lien. Remplace le partage de KAN-11 (`POST` et `DELETE /publish`)
class MassStatusTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        // Le 20 novembre 2026 : la messe du 29 est à venir
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->userWithRole(RoleName::Member));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_new_mass_is_a_draft(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson("/api/masses/{$this->mass->id}")->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertSame(MassStatus::Draft, $this->mass->fresh()->status);
        $this->assertNull($this->mass->fresh()->share_token);
    }

    // « Prête » : le programme reçoit son lien de partage
    public function test_a_ready_program_gets_a_share_link(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.status', 'ready');

        $token = $response->json('data.share_token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $token);
        $this->assertSame($token, $this->mass->fresh()->share_token);
        $this->assertSame(MassStatus::Ready, $this->mass->fresh()->status);
        $this->getJson("/api/public/masses/{$token}")->assertOk();
    }

    // Repassé en brouillon : le lien ne mène plus nulle part ; prêt de nouveau, le même lien revient
    public function test_back_to_draft_hides_the_program_and_keeps_its_link(): void
    {
        Sanctum::actingAs($this->member);
        $token = $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->json('data.share_token');

        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'draft',])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.share_token', null);
        $this->getJson("/api/public/masses/{$token}")->assertNotFound();

        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])
            ->assertOk()
            ->assertJsonPath('data.share_token', $token);
        $this->getJson("/api/public/masses/{$token}")->assertOk();
    }

    // « Terminé » : un programme prêt le devient le lendemain de la messe, à minuit à Antananarivo (UTC+3) ; il reste lisible
    public function test_a_ready_program_is_done_the_day_after_the_mass(): void
    {
        Sanctum::actingAs($this->member);
        $token = $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->json('data.share_token');

        Carbon::setTestNow('2026-11-29 20:59:59');
        $this->getJson("/api/masses/{$this->mass->id}")->assertJsonPath('data.status', 'ready');

        Carbon::setTestNow('2026-11-29 21:00:00');
        $this->getJson("/api/masses/{$this->mass->id}")->assertJsonPath('data.status', 'done');
        $this->getJson('/api/masses?period=past')->assertJsonPath('data.0.status', 'done');
        $this->getJson("/api/masses/{$this->mass->id}/program")->assertJsonPath('data.status', 'done');
        $this->getJson("/api/public/masses/{$token}")->assertOk();
        // Rien n'est écrit : le statut rangé reste « prêt »
        $this->assertSame(MassStatus::Ready, $this->mass->fresh()->status);
    }

    // Un brouillon reste un brouillon une fois la date passée
    public function test_a_draft_stays_a_draft_once_the_mass_is_past(): void
    {
        Sanctum::actingAs($this->member);
        Carbon::setTestNow('2026-12-15 10:00:00');

        $this->getJson("/api/masses/{$this->mass->id}")->assertJsonPath('data.status', 'draft');
    }

    // La liste et le programme portent le statut ; le programme ne donne le jeton qu'à un programme qui n'est pas un brouillon
    public function test_the_list_and_the_program_carry_the_status(): void
    {
        Sanctum::actingAs($this->member);
        $this->getJson('/api/masses')->assertOk()->assertJsonPath('data.0.status', 'draft');
        $this->getJson("/api/masses/{$this->mass->id}/program")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.share_token', null);

        $token = $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->json('data.share_token');

        $this->getJson('/api/masses')->assertJsonPath('data.0.status', 'ready');
        $this->getJson("/api/masses/{$this->mass->id}/program")
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.share_token', $token);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidStatuses(): array
    {
        return [
            'absent'       => [null, 'Le statut est obligatoire.',],
            'terminé'      => ['done', 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',],
            'inconnu'      => ['published', 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',],
            'nombre'       => [1, 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',],
            'en majuscule' => ['READY', 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',],
        ];
    }

    // « Terminé » ne se choisit pas ; un statut inconnu est refusé et rien ne change
    #[DataProvider('invalidStatuses')]
    public function test_an_invalid_status_is_refused(mixed $status, string $message): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => $status,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => $message,]);
        $this->assertSame(MassStatus::Draft, $this->mass->fresh()->status);
    }

    // Une messe inconnue donne un 404, même avec un statut invalide (la messe est lue avant la validation)
    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson('/api/masses/999/status', ['status' => 'ready',])->assertNotFound();
        $this->putJson('/api/masses/999/status', ['status' => 'done',])->assertNotFound();
    }

    // Décision du cadrage : toute personne qui peut modifier la messe change son statut, même si elle ne l'a pas créée
    #[DataProvider('roles')]
    public function test_every_role_sets_the_status_of_a_mass_created_by_someone_else(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertOk();
        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'draft',])->assertOk();
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function roles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    // 403 avant tout 404 pour un compte sans rôle, compte en attente refusé, invité non connecté
    public function test_only_validated_members_set_the_status(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertForbidden();
        $this->putJson('/api/masses/999/status', ['status' => 'ready',])->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertUnauthorized();

        $this->assertSame(MassStatus::Draft, $this->mass->fresh()->status);
    }

    // Le statut et le jeton ne se saisissent pas avec la messe : sa modification ne les touche pas
    public function test_the_status_is_never_taken_from_the_mass_input(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/masses/{$this->mass->id}", [
            'date'            => '2026-11-29',
            'liturgical_name' => '1er dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
            'status'          => 'ready',
            'share_token'     => str_repeat('a', 32),
        ])->assertOk()->assertJsonPath('data.status', 'draft');

        $this->assertSame(MassStatus::Draft, $this->mass->fresh()->status);
        $this->assertNull($this->mass->fresh()->share_token);
    }

    // Une copie (KAN-24) d'un programme prêt est un brouillon, sans lien
    public function test_a_copy_of_a_ready_program_is_a_draft(): void
    {
        Sanctum::actingAs($this->member);
        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertOk();

        $id = $this->postJson("/api/masses/{$this->mass->id}/duplicate", [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->assertNull(Mass::findOrFail($id)->share_token);
    }

    // Sous PostgreSQL, la messe est verrouillée pendant le changement : deux changements passent l'un après l'autre
    public function test_the_mass_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->member);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson("/api/masses/{$this->mass->id}/status", ['status' => 'ready',])->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'),
        ));
    }

    // Migration (décision du cadrage) : passées, prêtes ; à venir et partagées, prêtes ; les autres, brouillons. Une messe
    // prête sans lien en reçoit un
    public function test_the_migration_gives_existing_masses_their_status(): void
    {
        $migration = $this->statusMigration();
        $migration->down();
        $creator = $this->userWithRole(RoleName::Member);
        $past = $this->createMass($creator, '2026-11-01');
        $pastShared = $this->createMass($creator, '2026-11-08');
        $pastShared->forceFill(['is_public' => true, 'share_token' => str_repeat('p', 32),])->save();
        $futureShared = $this->createMass($creator, '2026-12-13');
        $futureShared->forceFill(['is_public' => true, 'share_token' => str_repeat('f', 32),])->save();
        $futurePublicWithoutLink = $this->createMass($creator, '2026-12-20');
        $futurePublicWithoutLink->forceFill(['is_public' => true,])->save();
        // Aujourd'hui (20 novembre à Antananarivo) compte avec les messes à venir
        $today = $this->createMass($creator, '2026-11-20');

        $migration->up();

        $row = fn (Mass $mass) => DB::table('masses')->where('id', $mass->id)->first();
        $this->assertSame('ready', $row($past)->status);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $row($past)->share_token);
        $this->assertSame('ready', $row($pastShared)->status);
        $this->assertSame(str_repeat('p', 32), $row($pastShared)->share_token);
        $this->assertSame('ready', $row($futureShared)->status);
        $this->assertSame(str_repeat('f', 32), $row($futureShared)->share_token);
        $this->assertSame('draft', $row($futurePublicWithoutLink)->status);
        $this->assertNull($row($futurePublicWithoutLink)->share_token);
        $this->assertSame('draft', $row($today)->status);
        $this->assertSame('draft', $row($this->mass)->status);
    }

    private function statusMigration(): Migration
    {
        return require database_path('migrations/2026_12_02_000009_add_status_to_masses_table.php');
    }
}
