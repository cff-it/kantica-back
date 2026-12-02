<?php

namespace Tests\Feature\Song;

use App\Models\Libretto;
use App\Models\Song;
use App\Models\SongLibretto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

// Migration des livrets (KAN-96) : une couleur par livret (reprise de la première couleur du MCD), nom unique, et la page
// d'un chant dans chaque livret à la place de la position
class LibrettiMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_colour_becomes_the_colour_of_the_libretto(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('libretti')->insert([
            ['uuid' => 'b0000000-0000-4000-8000-000000000001', 'name' => 'Livret bleu', 'color_one' => '#3A6FC9', 'color_two' => '#ffffff', 'created_at' => now(), 'updated_at' => now(),],
            ['uuid' => 'b0000000-0000-4000-8000-000000000002', 'name' => 'Livret rouge', 'color_one' => 'rouge', 'color_two' => null, 'created_at' => now(), 'updated_at' => now(),],
            ['uuid' => 'b0000000-0000-4000-8000-000000000003', 'name' => 'Livret vert', 'color_one' => null, 'color_two' => null, 'created_at' => now(), 'updated_at' => now(),],
        ]);

        $migration->up();

        $this->assertSame(
            ['Livret bleu' => '#3a6fc9', 'Livret rouge' => '#3a6fc9', 'Livret vert' => '#3a6fc9',],
            DB::table('libretti')->orderBy('name')->pluck('color', 'name')->all(),
        );
        $this->assertFalse(Schema::hasColumn('libretti', 'color_one'));
        $this->assertFalse(Schema::hasColumn('libretti', 'color_two'));
        $this->assertTrue(Schema::hasColumn('song_libretti', 'page'));
        $this->assertFalse(Schema::hasColumn('song_libretti', 'position'));
    }

    public function test_the_first_colour_is_kept_in_lower_case(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('libretti')->insert(['uuid' => 'b0000000-0000-4000-8000-000000000004', 'name' => 'Livret or', 'color_one' => '#C9A227', 'created_at' => now(), 'updated_at' => now(),]);

        $migration->up();

        $this->assertSame('#c9a227', DB::table('libretti')->value('color'));
    }

    // Un chant rangé dans un livret avant la migration n'a pas de page : on s'arrête avant tout changement, en le nommant
    public function test_the_migration_stops_on_songs_without_page(): void
    {
        $migration = $this->migration();
        $migration->down();
        $song = Song::create(['title' => 'Gloria',]);
        $librettoId = DB::table('libretti')->insertGetId(['uuid' => 'b0000000-0000-4000-8000-000000000005', 'name' => 'Livret bleu', 'created_at' => now(), 'updated_at' => now(),]);
        DB::table('song_libretti')->insert(['uuid' => 'c0000000-0000-4000-8000-000000000001', 'song_id' => $song->id, 'libretto_id' => $librettoId, 'position' => 0, 'created_at' => now(), 'updated_at' => now(),]);

        try {
            $migration->up();
            $this->fail('La migration aurait dû s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('« Gloria » (Livret bleu)', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('libretti', 'color_one'));
        $this->assertTrue(Schema::hasColumn('song_libretti', 'position'));
    }

    public function test_the_migration_stops_on_duplicate_names(): void
    {
        $migration = $this->migration();
        $migration->down();
        DB::table('libretti')->insert([
            ['uuid' => 'b0000000-0000-4000-8000-000000000006', 'name' => 'Livret bleu', 'created_at' => now(), 'updated_at' => now(),],
            ['uuid' => 'b0000000-0000-4000-8000-000000000007', 'name' => 'Livret bleu', 'created_at' => now(), 'updated_at' => now(),],
        ]);

        $this->expectExceptionObject(new RuntimeException('Livrets de même nom, à corriger avant la migration : Livret bleu.'));

        $migration->up();
    }

    // Le nom du livret est unique en base (filet de la règle de validation)
    public function test_the_name_is_unique_in_the_database(): void
    {
        Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);

        $this->expectException(UniqueConstraintViolationException::class);

        Libretto::create(['name' => 'Livret bleu', 'color' => '#9e1b1b',]);
    }

    // Un chant n'a qu'une page par livret, en base aussi
    public function test_a_song_has_one_page_per_libretto_in_the_database(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $libretto->id, 'page' => 41,]);

        $this->expectException(UniqueConstraintViolationException::class);

        SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $libretto->id, 'page' => 42,]);
    }

    public function test_the_migration_can_be_rolled_back(): void
    {
        Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);

        $this->migration()->down();

        $this->assertSame('#3a6fc9', DB::table('libretti')->value('color_one'));
        $this->assertFalse(Schema::hasColumn('libretti', 'color'));
        $this->assertTrue(Schema::hasColumn('song_libretti', 'position'));
        $this->assertFalse(Schema::hasColumn('song_libretti', 'page'));
    }

    // Les pages saisies seraient perdues : le retour arrière s'arrête
    public function test_the_rollback_stops_when_pages_exist(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $libretto->id, 'page' => 41,]);

        try {
            $this->migration()->down();
            $this->fail('Le retour arrière aurait dû s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Des chants ont une page dans un livret', $exception->getMessage());
        }

        $this->assertSame(41, SongLibretto::value('page'));
        $this->assertTrue(Schema::hasColumn('libretti', 'color'));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_02_000002_add_page_to_song_libretti_table.php');
    }
}
