<?php

namespace Tests\Feature\Mass;

use App\Models\MassPartType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

// Types de partie d'une messe (migration 2026_11_30_000001, KAN-21) : les sept parties de la maquette, dans l'ordre liturgique
class MassPartTypesMigrationTest extends TestCase
{
    use RefreshDatabase;

    // Avant la structure des messes (KAN-107), dont le retour arrière rend les sept parties de KAN-21
    public function test_the_seven_parts_are_created_in_liturgical_order(): void
    {
        $this->structureMigration()->down();

        $types = MassPartType::orderBy('position')->get();

        $this->assertSame(
            ['Entrée', 'Kyrie', 'Offertoire', 'Sanctus', 'Agnus Dei', 'Communion', 'Envoi',],
            $types->pluck('name')->all(),
        );
        $this->assertSame(range(1, 7), $types->pluck('position')->all());
    }

    // Rejouée sur des types existants : ceux de la maquette prennent leur place sans doublon, les autres passent après l'Envoi
    public function test_existing_types_are_kept_and_ordered(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('mass_part_types')->delete();
        $gloria = DB::table('mass_part_types')->insertGetId(['name' => 'Gloria', 'created_at' => now(), 'updated_at' => now(),]);
        $kyrie = DB::table('mass_part_types')->insertGetId(['name' => 'Kyrie', 'created_at' => now(), 'updated_at' => now(),]);

        $migration->up();

        $this->assertDatabaseCount('mass_part_types', 8);
        $this->assertSame(2, MassPartType::findOrFail($kyrie)->position);
        $this->assertSame(8, MassPartType::findOrFail($gloria)->position);
        $this->assertSame(1, MassPartType::where('name', 'Kyrie')->count());
    }

    // Des types en double ne sont pas fusionnés : la migration s'arrête et les liste, rien n'est modifié
    public function test_the_migration_stops_on_duplicate_names(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('mass_part_types')->delete();
        DB::table('mass_part_types')->insert([
            ['name' => 'Kyrie', 'created_at' => now(), 'updated_at' => now(),],
            ['name' => 'Kyrie', 'created_at' => now(), 'updated_at' => now(),],
        ]);

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser les types en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Types de partie de messe en double, à corriger avant de migrer : Kyrie.',
                $exception->getMessage(),
            );
        }

        $this->assertDatabaseCount('mass_part_types', 2);
    }

    // Un nom unique : un second « Kyrie » est refusé par la base
    public function test_the_name_of_a_part_type_is_unique(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mass_part_types')->insert(['name' => 'Kyrie', 'position' => 9, 'created_at' => now(), 'updated_at' => now(),]);
    }

    private function structureMigration(): Migration
    {
        return require database_path('migrations/2026_12_02_000011_turn_mass_part_types_into_mass_structure.php');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_30_000001_add_position_to_mass_part_types_table.php');
    }
}
