<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// POST et DELETE /api/masses/{mass}/publish (KAN-11) : tout membre validé partage le programme d'une messe (lien public) ou
// arrête le partage
class PublishMassTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->userWithRole(RoleName::Member));
    }

    // Une messe est privée à sa création
    public function test_a_new_mass_is_private(): void
    {
        $this->assertFalse($this->mass->fresh()->is_public);
        $this->assertNull($this->mass->fresh()->share_token);
    }

    public function test_publishing_gives_the_mass_a_share_token(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->postJson("/api/masses/{$this->mass->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.is_public', true);

        $token = $response->json('data.share_token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $token);
        $this->assertSame($token, $this->mass->fresh()->share_token);
        $this->assertTrue($this->mass->fresh()->is_public);
    }

    // Le programme de l'écran « Programme » (membres) porte le jeton quand la messe est partagée, `null` sinon
    public function test_the_program_carries_the_share_token(): void
    {
        Sanctum::actingAs($this->member);
        $this->getJson("/api/masses/{$this->mass->id}/program")->assertOk()->assertJsonPath('data.share_token', null);

        $token = $this->postJson("/api/masses/{$this->mass->id}/publish")->json('data.share_token');
        $this->getJson("/api/masses/{$this->mass->id}/program")->assertJsonPath('data.share_token', $token);

        $this->deleteJson("/api/masses/{$this->mass->id}/publish")->assertOk();
        $this->getJson("/api/masses/{$this->mass->id}/program")->assertJsonPath('data.share_token', null);
    }

    // Partager de nouveau garde le même lien
    public function test_publishing_twice_keeps_the_same_link(): void
    {
        Sanctum::actingAs($this->member);

        $first = $this->postJson("/api/masses/{$this->mass->id}/publish")->assertOk()->json('data.share_token');
        $second = $this->postJson("/api/masses/{$this->mass->id}/publish")->assertOk()->json('data.share_token');

        $this->assertSame($first, $second);
    }

    // Arrêter le partage efface le lien ; un nouveau partage en donne un autre
    public function test_unpublishing_revokes_the_link(): void
    {
        Sanctum::actingAs($this->member);
        $first = $this->postJson("/api/masses/{$this->mass->id}/publish")->json('data.share_token');

        $this->deleteJson("/api/masses/{$this->mass->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.is_public', false)
            ->assertJsonPath('data.share_token', null);
        $this->getJson("/api/public/masses/{$first}")->assertNotFound();

        $second = $this->postJson("/api/masses/{$this->mass->id}/publish")->json('data.share_token');
        $this->assertNotSame($first, $second);
        $this->getJson("/api/public/masses/{$first}")->assertNotFound();
        $this->getJson("/api/public/masses/{$second}")->assertOk();
    }

    // Décision du cadrage : tout membre partage, et arrête le partage, même pour une messe qu'il n'a pas créée (comme il la
    // compose) ; seule la suppression de la messe est réservée à son créateur et à l'admin
    public function test_any_member_may_stop_sharing_a_mass_created_by_someone_else(): void
    {
        $other = $this->userWithRole(RoleName::Member);
        $this->assertNotSame($other->id, $this->mass->created_by);
        Sanctum::actingAs($this->member);
        $token = $this->postJson("/api/masses/{$this->mass->id}/publish")->json('data.share_token');

        Sanctum::actingAs($other);
        $this->deleteJson("/api/masses/{$this->mass->id}/publish")->assertOk();

        $this->getJson("/api/public/masses/{$token}")->assertNotFound();
        $this->assertFalse($this->mass->fresh()->is_public);
    }

    // Deux messes ne partagent jamais le même lien
    public function test_each_mass_gets_its_own_link(): void
    {
        Sanctum::actingAs($this->member);
        $other = $this->createMass($this->member, '2026-12-06');

        $this->assertNotSame(
            $this->postJson("/api/masses/{$this->mass->id}/publish")->json('data.share_token'),
            $this->postJson("/api/masses/{$other->id}/publish")->json('data.share_token'),
        );
    }

    // Le jeton ne se saisit pas : ni la création ni la modification d'une messe ne le posent
    public function test_the_token_is_never_taken_from_the_input(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson("/api/masses/{$this->mass->id}", [
            'date'            => '2026-11-29',
            'liturgical_name' => '1er dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
            'share_token'     => str_repeat('a', 32),
            'is_public'       => true,
        ])->assertOk();

        $this->assertNull($this->mass->fresh()->share_token);
        $this->assertFalse($this->mass->fresh()->is_public);
    }

    // Une copie (KAN-24) d'une messe partagée est privée, sans lien
    public function test_a_copy_of_a_published_mass_is_private(): void
    {
        Sanctum::actingAs($this->member);
        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertOk();

        $id = $this->postJson("/api/masses/{$this->mass->id}/duplicate", [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated()->assertJsonPath('data.is_public', false)->json('data.id');

        $this->assertNull(Mass::findOrFail($id)->share_token);
    }

    #[DataProvider('roles')]
    public function test_every_role_shares_a_mass(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertOk();
        $this->deleteJson("/api/masses/{$this->mass->id}/publish")->assertOk();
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

    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/masses/999/publish')->assertNotFound();
        $this->deleteJson('/api/masses/999/publish')->assertNotFound();
    }

    // 403 avant tout 404 pour un compte sans rôle, compte en attente refusé, invité non connecté
    public function test_only_validated_members_share_a_mass(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertForbidden();
        $this->postJson('/api/masses/999/publish')->assertForbidden();
        $this->deleteJson("/api/masses/{$this->mass->id}/publish")->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertForbidden();

        $this->assertFalse($this->mass->fresh()->is_public);
    }

    public function test_a_guest_cannot_share_a_mass(): void
    {
        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertUnauthorized();
        $this->deleteJson("/api/masses/{$this->mass->id}/publish")->assertUnauthorized();
    }

    // Sous PostgreSQL, la messe est verrouillée pendant le partage : deux partages simultanés donnent le même lien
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

        $this->postJson("/api/masses/{$this->mass->id}/publish")->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'),
        ));
    }

    // Migration : les messes existantes redeviennent privées (aucune n'avait de lien), le jeton est unique
    public function test_the_migration_makes_existing_masses_private(): void
    {
        $migration = $this->shareTokenMigration();
        $migration->down();
        DB::table('masses')->update(['is_public' => true,]);

        $migration->up();

        $this->assertSame(0, DB::table('masses')->where('is_public', true)->count());
        $this->mass->forceFill(['share_token' => str_repeat('a', 32),])->save();
        $other = $this->createMass($this->member, '2026-12-06');

        $this->expectException(UniqueConstraintViolationException::class);
        $other->forceFill(['share_token' => str_repeat('a', 32),])->save();
    }

    private function shareTokenMigration(): Migration
    {
        return require database_path('migrations/2026_11_30_000005_add_share_token_to_masses_table.php');
    }
}
