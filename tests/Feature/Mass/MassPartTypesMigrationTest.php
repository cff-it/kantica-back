<?php

namespace Tests\Feature\Mass;

use App\Models\MassPartType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Types de partie d'une messe (migration 2026_11_30_000001, KAN-21) : les sept parties de la maquette, dans l'ordre liturgique
class MassPartTypesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seven_parts_are_created_in_liturgical_order(): void
    {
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

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_30_000001_add_position_to_mass_part_types_table.php');
    }
}
