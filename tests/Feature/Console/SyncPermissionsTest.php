<?php

namespace Tests\Feature\Console;

use App\Actions\Deploy\SyncPermissionsAction;
use App\Actions\Deploy\SyncRolesAction;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

// Étape « Droits » de `app:deploy` (KAN-114) : les huit droits existent, et un droit reçoit ses rôles de départ à sa création
// seulement ; ensuite, seul l'admin les règle (tableau des droits)
class SyncPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'kantica.super_admin.mail'     => 'admin@example.com',
            'kantica.super_admin.password' => 'Password123!',
        ]);
    }

    // Membre : modifier les messes ; Bureau : tout sauf le répertoire et les partitions ; Admin : aucune permission enregistrée
    public function test_the_deploy_creates_the_rights_with_their_starting_roles(): void
    {
        $this->artisan('app:deploy', ['--skip-migrate' => true,])
            ->expectsOutputToContain('Droits')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing(PermissionName::values(), Permission::pluck('name')->all());
        $this->assertSame([], $this->rightsOf(RoleName::Admin));
        $this->assertSame(['edit_masses',], $this->rightsOf(RoleName::Member));
        $this->assertSame(
            ['edit_masses', 'configure_masses', 'manage_members', 'manage_events', 'record_attendances', 'track_dues',],
            $this->rightsOf(RoleName::Bureau),
        );
    }

    // Idempotente : rejouée, elle ne crée rien et ne redonne pas un droit que l'admin a retiré
    public function test_it_never_gives_back_a_right_removed_by_the_admin(): void
    {
        app(SyncRolesAction::class)();
        $this->assertSame(count(PermissionName::cases()), app(SyncPermissionsAction::class)());
        Role::findByName(RoleName::Bureau->value, 'web')->revokePermissionTo(PermissionName::TrackDues->value);
        Role::findByName(RoleName::Member->value, 'web')->givePermissionTo(PermissionName::UploadScores->value);

        $this->assertSame(0, app(SyncPermissionsAction::class)());

        $this->assertNotContains('track_dues', $this->rightsOf(RoleName::Bureau));
        $this->assertSame(['upload_scores', 'edit_masses',], $this->rightsOf(RoleName::Member));
        $this->assertSame(count(PermissionName::cases()), Permission::count());
    }

    // Un droit qui manque (ajouté par une version suivante) est créé avec ses rôles de départ, sans toucher aux autres
    public function test_a_missing_right_is_created_with_its_starting_roles(): void
    {
        app(SyncRolesAction::class)();
        app(SyncPermissionsAction::class)();
        Permission::findByName(PermissionName::EditMasses->value, 'web')->delete();
        Role::findByName(RoleName::Bureau->value, 'web')->revokePermissionTo(PermissionName::TrackDues->value);

        $this->assertSame(1, app(SyncPermissionsAction::class)());

        $this->assertSame(['edit_masses',], $this->rightsOf(RoleName::Member));
        $this->assertContains('edit_masses', $this->rightsOf(RoleName::Bureau));
        $this->assertNotContains('track_dues', $this->rightsOf(RoleName::Bureau));
    }

    // Un cache de Spatie périmé ne fait pas échouer l'étape (revue de la PR) : un droit déjà en base mais absent du cache (rempli
    // par l'ancien conteneur pendant le déploiement précédent) n'est pas recréé, ce que refuserait l'index unique. Le cache est
    // vidé à la fin : il rend les huit droits
    public function test_a_stale_permission_cache_does_not_break_the_step(): void
    {
        app(SyncRolesAction::class)();
        app(SyncPermissionsAction::class)();
        Permission::findByName(PermissionName::TrackDues->value, 'web')->delete();
        $registrar = app(PermissionRegistrar::class);
        $this->assertNotContains('track_dues', $registrar->getPermissions()->pluck('name'));
        DB::table('permissions')->insert([
            'name'       => PermissionName::TrackDues->value,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, app(SyncPermissionsAction::class)());

        $this->assertSame(count(PermissionName::cases()), Permission::count());
        $this->assertEqualsCanonicalizing(PermissionName::values(), $registrar->getPermissions()->pluck('name')->all());
    }

    /**
     * @return list<string>
     */
    private function rightsOf(RoleName $role): array
    {
        return PermissionName::inOrder(Role::findByName($role->value, 'web')->permissions()->pluck('name'));
    }
}
