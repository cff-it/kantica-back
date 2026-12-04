<?php

namespace Tests\Feature\User;

use App\Enums\PermissionName;
use App\Models\Commission;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Tables des commissions (KAN-114) : aucune commission créée d'office ; le retour arrière retire leurs droits avec elles et
// laisse ceux des rôles
class CommissionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_commission_exists_after_the_migration(): void
    {
        $this->assertTrue(Schema::hasTable('commissions'));
        $this->assertTrue(Schema::hasTable('commission_user'));
        $this->assertSame(0, Commission::count());
    }

    public function test_rolling_back_removes_the_commissions_and_their_rights_only(): void
    {
        $this->seed(RoleSeeder::class);
        $commission = Commission::create(['name' => 'Musique',]);
        $commission->givePermissionTo(PermissionName::UploadScores->value);
        $commission->members()->attach(User::factory()->create()->id);
        $roleRights = DB::table('role_has_permissions')->count();

        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('commissions'));
        $this->assertFalse(Schema::hasTable('commission_user'));
        $this->assertSame(0, DB::table('model_has_permissions')->where('model_type', Commission::class)->count());
        $this->assertSame($roleRights, DB::table('role_has_permissions')->count());
        $this->assertSame(['edit_masses',], Role::findByName('membre', 'web')->permissions()->pluck('name')->all());

        $this->migration()->up();
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_04_000003_create_commissions_tables.php');
    }
}
