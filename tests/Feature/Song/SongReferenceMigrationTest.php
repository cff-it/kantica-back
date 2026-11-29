<?php

namespace Tests\Feature\Song;

use App\Repositories\SongRepository;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

// KAN-13 : migration de l'index unique sur `songs.reference`. La base de test l'a déjà appliquée : on la défait, on prépare
// des données « d'avant la règle », puis on la rejoue (comme pour l'unicité des présences, KAN-12)
class SongReferenceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_29_000000_add_unique_reference_to_songs_table.php');
    }

    private function insertSong(string $title, ?string $reference): void
    {
        DB::table('songs')->insert(['uuid' => (string) Str::uuid(), 'title' => $title, 'reference' => $reference,]);
    }

    // Choisir le cantique à supprimer est une décision métier : la migration s'arrête, liste les références en double et
    // ne supprime rien
    public function test_the_migration_stops_and_lists_the_existing_duplicate_references(): void
    {
        $migration = $this->migration();
        $migration->down();

        $this->insertSong('Il est né le divin Enfant', '041');
        $this->insertSong('Il est né (copie)', '041');
        $this->insertSong('Minuit, chrétiens', '058');
        $this->insertSong('Minuit (copie)', '058');
        $this->insertSong('Ave Maria', '005');

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser les références en double.');
        } catch (RuntimeException $e) {
            $this->assertSame('Références de cantiques en double, à corriger avant de migrer : 041, 058.', $e->getMessage());
        }

        $this->assertDatabaseCount('songs', 5);
    }

    public function test_the_migration_applies_without_duplicates_and_keeps_several_songs_without_reference(): void
    {
        $migration = $this->migration();
        $migration->down();

        $this->insertSong('Il est né le divin Enfant', '041');
        $this->insertSong('Minuit, chrétiens', '058');
        $this->insertSong('Sans référence', null);
        $this->insertSong('Autre sans référence', null);

        $migration->up();

        $this->assertDatabaseCount('songs', 4);

        // L'index refuse désormais un doublon, mais pas plusieurs cantiques sans référence
        $this->insertSong('Encore sans référence', null);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->insertSong('Doublon', '041');
    }

    // SongRepository::isReferenceViolation() reconnaît la violation au nom de l'index dans le message de la base (revue de la
    // PR #24) : si la migration le renomme, ce test échoue au lieu d'un 500 silencieux sur une course
    public function test_the_unique_index_has_the_name_the_repository_looks_for(): void
    {
        $names = array_column(Schema::getIndexes('songs'), 'name');

        $this->assertContains(SongRepository::REFERENCE_UNIQUE_INDEX, $names);
    }
}
