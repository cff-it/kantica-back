<?php

namespace Tests\Feature\Song;

use App\Models\Song;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

// Migration des strophes (KAN-97) : colonne `label`, et l'ancien type « pont » devient une strophe « autre » libellée
// « Pont », sans perte de texte
class SectionLabelMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_former_bridges_become_other_sections_labelled_pont(): void
    {
        $migration = $this->migration();
        $migration->down();
        $song = Song::create(['title' => 'Gloria',]);
        DB::table('song_sections')->insert([
            ['uuid' => 'a0000000-0000-4000-8000-000000000001', 'song_id' => $song->id, 'type' => 'couplet', 'lyrics' => 'Un', 'position' => 0, 'created_at' => now(), 'updated_at' => now(),],
            ['uuid' => 'a0000000-0000-4000-8000-000000000002', 'song_id' => $song->id, 'type' => 'pont', 'lyrics' => 'Passage', 'position' => 1, 'created_at' => now(), 'updated_at' => now(),],
        ]);

        $migration->up();

        $this->assertSame(
            [['couplet', null, 'Un',], ['autre', 'Pont', 'Passage',],],
            DB::table('song_sections')->orderBy('position')->get()->map(fn ($row) => [$row->type, $row->label, $row->lyrics,])->all(),
        );
    }

    // Retour arrière : les strophes libellées « Pont », quelle qu'en soit la casse, redeviennent des ponts
    public function test_the_migration_can_be_rolled_back(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $song->sections()->create(['type' => 'autre', 'label' => 'Pont', 'lyrics' => 'Passage', 'position' => 0,]);
        $song->sections()->create(['type' => 'autre', 'label' => 'pont', 'lyrics' => 'Autre passage', 'position' => 1,]);
        $song->sections()->create(['type' => 'couplet', 'lyrics' => 'Un', 'position' => 2,]);

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('song_sections', 'label'));
        $this->assertSame(['pont', 'pont', 'couplet',], DB::table('song_sections')->orderBy('position')->pluck('type')->all());
    }

    // Une strophe « autre » qui n'est pas un pont n'a pas d'équivalent : le retour arrière s'arrête avant tout changement
    // et la nomme, plutôt que de perdre son libellé
    public function test_the_rollback_stops_on_other_sections_that_are_not_bridges(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $song->sections()->create(['type' => 'autre', 'label' => 'Pont', 'lyrics' => 'Passage', 'position' => 0,]);
        $song->sections()->create(['type' => 'autre', 'label' => 'Coda', 'lyrics' => 'Fin', 'position' => 1,]);

        try {
            $this->migration()->down();
            $this->fail('Le retour arrière aurait dû s\'arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('« Coda » (Gloria)', $exception->getMessage());
            $this->assertStringNotContainsString('« Pont »', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('song_sections', 'label'));
        $this->assertSame(['autre', 'autre',], DB::table('song_sections')->orderBy('position')->pluck('type')->all());
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_02_000001_add_label_to_song_sections_table.php');
    }
}
