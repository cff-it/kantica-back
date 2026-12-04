<?php

namespace Tests\Feature\User;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Migration du rôle « Secrétaire » en « Bureau » (KAN-113, décision du cadrage du lot 7 : mêmes droits, rôle renommé et non
// recréé) : les comptes gardent leur rôle sous son nouveau nom
class BureauRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Le rôle « secretaire » devient « bureau » : même ligne, mêmes comptes ; les autres rôles ne bougent pas
    public function test_the_secretary_role_becomes_bureau_with_its_accounts(): void
    {
        $migration = $this->migration();
        $migration->down();
        $roleId = Role::findByName('secretaire', 'web')->id;
        $secretary = $this->userWithRole('secretaire');
        $member = $this->userWithRole(RoleName::Member->value);

        $migration->up();

        $this->assertSame($roleId, Role::findByName(RoleName::Bureau->value, 'web')->id);
        $this->assertFalse(Role::query()->where('name', 'secretaire')->exists());
        $this->assertSame([RoleName::Bureau->value,], $secretary->fresh()->getRoleNames()->all());
        $this->assertSame([RoleName::Member->value,], $member->fresh()->getRoleNames()->all());

        // Le compte garde ses droits : le bureau valide les comptes, comme la secrétaire avant lui
        Sanctum::actingAs($secretary->fresh());
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.roles', [RoleName::Bureau->value,]);
        $this->getJson('/api/members')->assertOk();
    }

    // Si « bureau » existe déjà à côté de « secretaire », les comptes de « secretaire » passent à « bureau » sans doublon, et
    // « secretaire » disparaît avec ses permissions
    public function test_both_roles_are_merged_when_bureau_already_exists(): void
    {
        $secretaryRole = Role::create(['name' => 'secretaire', 'guard_name' => 'web',]);
        $secretaryRole->givePermissionTo(Permission::create(['name' => 'valider-les-comptes', 'guard_name' => 'web',]));
        $secretary = $this->userWithRole('secretaire');
        $bureau = $this->userWithRole(RoleName::Bureau->value);
        $both = $this->userWithRole('secretaire');
        $both->assignRole(RoleName::Bureau->value);

        $this->migration()->up();

        $bureauId = Role::findByName(RoleName::Bureau->value, 'web')->id;
        $this->assertFalse(Role::query()->where('name', 'secretaire')->exists());
        $this->assertFalse(DB::table('role_has_permissions')->where('role_id', $secretaryRole->id)->exists());
        $this->assertSame(0, DB::table('model_has_roles')->where('role_id', $secretaryRole->id)->count());
        $this->assertSame(3, DB::table('model_has_roles')->where('role_id', $bureauId)->count());

        foreach ([$secretary, $bureau, $both,] as $user) {
            $this->assertSame([RoleName::Bureau->value,], $user->fresh()->getRoleNames()->all());
        }
    }

    // Rejouée sans rôle « secretaire » (base déjà migrée, ou créée depuis), elle ne change rien
    public function test_the_migration_does_nothing_without_the_secretary_role(): void
    {
        $bureau = $this->userWithRole(RoleName::Bureau->value);
        $roles = Role::query()->orderBy('id')->pluck('name', 'id')->all();

        $this->migration()->up();

        $this->assertSame($roles, Role::query()->orderBy('id')->pluck('name', 'id')->all());
        $this->assertSame([RoleName::Bureau->value,], $bureau->fresh()->getRoleNames()->all());
    }

    // Retour arrière : « bureau » redevient « secretaire », avec ses comptes
    public function test_the_rollback_gives_the_secretary_role_back(): void
    {
        $bureau = $this->userWithRole(RoleName::Bureau->value);
        $roleId = Role::findByName(RoleName::Bureau->value, 'web')->id;

        $this->migration()->down();

        $this->assertSame($roleId, Role::findByName('secretaire', 'web')->id);
        $this->assertFalse(Role::query()->where('name', RoleName::Bureau->value)->exists());
        $this->assertSame(['secretaire',], $bureau->fresh()->getRoleNames()->all());
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_000001_rename_secretaire_role_to_bureau.php');
    }
}
