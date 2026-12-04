<?php

namespace Tests\Feature\Mass;

use App\Enums\MassRoleName;
use App\Models\MassRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

// Rôle de messe « Animation » (migration 2026_12_01_000000, KAN-26) : créé une seule fois, nom de rôle unique, un membre
// au plus une fois par rôle et par messe
class AnimationMassRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_animation_role_is_created_once(): void
    {
        $this->assertSame(1, MassRole::query()->where('name', MassRoleName::Animation->value)->count());
    }

    // Rejouée sur un rôle « Animation » existant (saisi à la main avant la migration) : il est gardé, sans doublon
    public function test_an_existing_animation_role_is_kept(): void
    {
        $migration = $this->migration();
        $migration->down();
        $existing = MassRole::query()->where('name', MassRoleName::Animation->value)->value('id');

        $migration->up();

        $this->assertSame([$existing,], MassRole::query()->where('name', MassRoleName::Animation->value)->pluck('id')->all());
    }

    // Des rôles en double ne sont pas fusionnés : la migration s'arrête et les liste, rien n'est modifié
    public function test_the_migration_stops_on_duplicate_role_names(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('mass_roles')->insert(['name' => 'Animation', 'created_at' => now(), 'updated_at' => now(),]);

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser les rôles en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Rôles de messe en double, à corriger avant de migrer : Animation.',
                $exception->getMessage(),
            );
        }

        $this->assertSame(2, MassRole::query()->where('name', 'Animation')->count());
    }

    // Des affectations en double ne sont pas fusionnées (chacune peut porter une note) : la migration s'arrête et les liste
    public function test_the_migration_stops_on_duplicate_assignments(): void
    {
        $migration = $this->migration();
        $migration->down();
        $roleId = MassRole::query()->where('name', MassRoleName::Animation->value)->value('id');
        $userId = DB::table('users')->insertGetId([
            'uuid'       => (string) Str::uuid(),
            'mail'       => 'animateur@example.com',
            'password'   => 'secret',
            'status'     => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $massId = DB::table('masses')->insertGetId(['uuid' => (string) Str::uuid(), 'date' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),]);
        $assignment = ['mass_id' => $massId, 'mass_role_id' => $roleId, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),];
        DB::table('mass_role_assignments')->insert([[...$assignment, 'notes' => null,], [...$assignment, 'notes' => 'Avec la guitare',],]);

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser les affectations en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                "Affectations de rôle de messe en double, à corriger avant de migrer : messe {$massId}, rôle {$roleId}, membre {$userId}.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(2, DB::table('mass_role_assignments')->count());
    }

    // Un nom de rôle unique : un second « Animation » est refusé par la base (deux saisies simultanées qui recréent le rôle
    // n'en font qu'un, `firstOrCreate` relit la ligne)
    public function test_the_name_of_a_mass_role_is_unique(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mass_roles')->insert(['name' => 'Animation', 'created_at' => now(), 'updated_at' => now(),]);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_01_000000_add_animation_mass_role.php');
    }
}
