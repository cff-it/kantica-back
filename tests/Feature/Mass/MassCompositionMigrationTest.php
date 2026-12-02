<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

// Migrations de la composition (KAN-7, KAN-17) : un seul cantique par partie, éléments de l'ordre de chant cochés par défaut
class MassCompositionMigrationTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Une partie avec plusieurs cantiques n'est pas corrigée à la place de l'utilisateur : la migration s'arrête et la liste
    public function test_the_migration_stops_on_parts_with_several_songs(): void
    {
        $part = $this->part($this->createMass($this->userWithRole(RoleName::Member)), 'Chant d\'entrée');
        $migration = $this->uniquePartMigration();
        $migration->down();
        foreach ([$this->venezDivinMessie(), $this->createSong('Rorate caeli'),] as $song) {
            DB::table('mass_songs')->insert(['mass_part_id' => $part->id, 'song_id' => $song->id, 'created_at' => now(), 'updated_at' => now(),]);
        }

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser une partie avec plusieurs cantiques.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                "Parties de messe avec plusieurs cantiques, à corriger avant de migrer : {$part->id}.",
                $exception->getMessage(),
            );
        }
    }

    public function test_a_part_has_one_song_at_most(): void
    {
        $part = $this->part($this->createMass($this->userWithRole(RoleName::Member)), 'Chant d\'entrée');
        DB::table('mass_songs')->insert(['mass_part_id' => $part->id, 'song_id' => $this->venezDivinMessie()->id,]);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('mass_songs')->insert(['mass_part_id' => $part->id, 'song_id' => $this->createSong('Rorate caeli')->id,]);
    }

    // Un élément écrit sans la colonne (avant KAN-17, ou par une autre voie) est chanté
    public function test_an_order_item_is_selected_by_default(): void
    {
        $part = $this->part($this->createMass($this->userWithRole(RoleName::Member)), 'Chant d\'entrée');
        $song = $this->venezDivinMessie();
        $massSongId = DB::table('mass_songs')->insertGetId(['mass_part_id' => $part->id, 'song_id' => $song->id,]);

        DB::table('mass_song_sections')->insert(['mass_song_id' => $massSongId, 'song_section_id' => $song->sections->first()->id, 'position' => 0,]);

        $this->assertTrue((bool) DB::table('mass_song_sections')->value('selected'));
    }

    private function uniquePartMigration(): Migration
    {
        return require database_path('migrations/2026_11_30_000004_add_unique_part_to_mass_songs_table.php');
    }
}
