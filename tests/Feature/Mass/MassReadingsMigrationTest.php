<?php

namespace Tests\Feature\Mass;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

// Migration 2026_12_02_000014 (KAN-109) : les éléments de départ reçoivent leur lecture du jour, reconnus par leur libellé ;
// les parties des messes existantes, celle de leur élément ; l'acclamation porte désormais un texte
class MassReadingsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_elements_and_existing_parts_receive_their_reading(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('mass_parts', 'reading'));
        DB::table('mass_part_types')->where('name', 'Acclamation')->update(['allows_text' => false,]);
        $massId = DB::table('masses')->insertGetId(['uuid' => (string) Str::uuid(), 'date' => '2026-11-29', 'created_at' => now(), 'updated_at' => now(),]);
        $parts = [];

        foreach (['Évangile', 'Acclamation', 'Kyrie',] as $position => $label) {
            $parts[$label] = DB::table('mass_parts')->insertGetId([
                'uuid'              => (string) Str::uuid(),
                'mass_id'           => $massId,
                'mass_part_type_id' => DB::table('mass_part_types')->where('name', $label)->value('id'),
                'position'          => $position + 1,
                'label'             => $label,
                'kind'              => $label === 'Évangile' ? 'lecture' : 'chant',
                'allows_song'       => $label !== 'Évangile',
                'allows_text'       => $label === 'Évangile',
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        }

        $migration->up();

        $this->assertSame(
            ['1re lecture' => 'lecture_1', 'Psaume' => 'psaume', '2e lecture' => 'lecture_2', 'Acclamation' => 'acclamation', 'Évangile' => 'evangile',],
            DB::table('mass_part_types')->whereNotNull('reading')->orderBy('position')->pluck('reading', 'name')->all(),
        );
        $this->assertTrue((bool) DB::table('mass_part_types')->where('name', 'Acclamation')->value('allows_text'));
        $this->assertSame('evangile', DB::table('mass_parts')->where('id', $parts['Évangile'])->value('reading'));
        $this->assertSame('acclamation', DB::table('mass_parts')->where('id', $parts['Acclamation'])->value('reading'));
        $this->assertTrue((bool) DB::table('mass_parts')->where('id', $parts['Acclamation'])->value('allows_text'));
        $this->assertNull(DB::table('mass_parts')->where('id', $parts['Kyrie'])->value('reading'));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_02_000014_add_readings_to_mass_parts.php');
    }
}
