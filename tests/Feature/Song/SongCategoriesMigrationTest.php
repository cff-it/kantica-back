<?php

namespace Tests\Feature\Song;

use App\Models\Song;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

// Migrations des thèmes liturgiques (KAN-23) puis des catégories de chants (KAN-95). Chaque test repart d'avant la
// migration voulue (`down()`), prépare des lignes, puis la rejoue : RefreshDatabase annule tout à la fin du test
class SongCategoriesMigrationTest extends TestCase
{
    use RefreshDatabase;

    // Un thème nommé comme l'un des cinq temps le devient, avec ses chants ; deux thèmes pour un même temps (« Noël » et
    // « Noel ») se fondent, sans chant en double ; les autres restent des thèmes ; l'ordinaire de départ est créé
    public function test_themes_become_categories_and_keep_their_songs(): void
    {
        $this->categoriesMigration()->down();
        // « Carême » et « Temps ordinaire », créés comme temps par la migration, sont redevenus des thèmes
        $careme = $this->themeId('Carême');
        $noelWithoutAccent = $this->insertTheme('noel');
        $eucharistie = $this->insertTheme('Eucharistie');
        $noel = $this->themeId('Noël');
        // Un thème nommé comme un moment de l'ordinaire, à la casse près, le devient avec ses chants
        $communion = $this->themeId('Communion');
        DB::table('song_themes')->where('id', $communion)->update(['name' => 'communion',]);
        $panis = $this->songWithThemes('Panis angelicus', [$communion,]);
        $adeste = $this->songWithThemes('Adeste fideles', [$noel,]);
        $minuit = $this->songWithThemes('Minuit, chrétiens', [$noelWithoutAccent,]);
        $both = $this->songWithThemes('Il est né', [$noel, $noelWithoutAccent,]);
        $lent = $this->songWithThemes('Attende Domine', [$careme,]);
        $adoro = $this->songWithThemes('Adoro te', [$eucharistie,]);

        $this->categoriesMigration()->up();

        $this->assertSame(
            ['family' => 'season', 'code' => 'christmas', 'name' => 'Noël', 'color' => '#c9a227',],
            $this->category($noel, ['family', 'code', 'name', 'color',]),
        );
        $this->assertDatabaseMissing('song_categories', ['id' => $noelWithoutAccent,]);
        $this->assertSame([$noel,], $this->categoryIdsOf($adeste));
        $this->assertSame([$noel,], $this->categoryIdsOf($minuit));
        $this->assertSame([$noel,], $this->categoryIdsOf($both));
        $this->assertSame(['family' => 'season', 'code' => 'lent',], $this->category($careme, ['family', 'code',]));
        $this->assertSame([$careme,], $this->categoryIdsOf($lent));
        $this->assertSame(['family' => 'theme', 'code' => null,], $this->category($eucharistie, ['family', 'code',]));
        $this->assertSame([$eucharistie,], $this->categoryIdsOf($adoro));
        $this->assertSame('theme', DB::table('song_categories')->where('name', 'Marial')->value('family'));
        $this->assertSame(
            ['advent', 'christmas', 'easter', 'lent', 'ordinary',],
            DB::table('song_categories')->where('family', 'season')->orderBy('code')->pluck('code')->all(),
        );
        $this->assertSame('#2e7d4f', DB::table('song_categories')->where('code', 'ordinary')->value('color'));
        $this->assertSame(17, DB::table('song_categories')->where('family', 'ordinary')->count());
        $this->assertSame(['family' => 'ordinary', 'name' => 'Communion',], $this->category($communion, ['family', 'name',]));
        $this->assertSame([$communion,], $this->categoryIdsOf($panis));
        $this->assertSame(['Pentecôte', 'Marial', 'Eucharistie',], DB::table('song_categories')->where('family', 'theme')->orderBy('id')->pluck('name')->all());
    }

    // Retour aux thèmes sans rien perdre : tables et colonne d'origine, chaque catégorie (temps, ordinaire de départ ou
    // ajouté par l'admin, thème) redevient un thème avec ses chants. Rejouée, la migration reprend les thèmes de même nom
    public function test_the_migration_can_be_rolled_back_without_losing_anything(): void
    {
        $kyrie = DB::table('song_categories')->where('name', 'Kyrie')->value('id');
        $lucernaire = DB::table('song_categories')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Lucernaire', 'color' => '#123456', 'family' => 'ordinary', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $song = Song::create(['title' => 'Kyrie',]);
        $song->categories()->attach([$kyrie, $lucernaire, DB::table('song_categories')->where('name', 'Avent')->value('id'),]);

        $this->categoriesMigration()->down();

        $this->assertTrue(Schema::hasTable('song_themes'));
        $this->assertTrue(Schema::hasColumn('song_song_theme', 'song_theme_id'));
        $this->assertFalse(Schema::hasTable('song_categories'));
        $this->assertFalse(Schema::hasColumn('song_themes', 'family'));
        $this->assertSame(25, DB::table('song_themes')->count());
        $this->assertEqualsCanonicalizing(['Avent', 'Kyrie', 'Lucernaire',], DB::table('song_song_theme')
            ->join('song_themes', 'song_themes.id', '=', 'song_song_theme.song_theme_id')
            ->where('song_id', $song->id)
            ->pluck('name')
            ->all());

        $this->categoriesMigration()->up();

        $this->assertSame(['family' => 'ordinary', 'name' => 'Kyrie',], $this->category($kyrie, ['family', 'name',]));
        $this->assertSame('theme', DB::table('song_categories')->where('id', $lucernaire)->value('family'));
        $this->assertSame(25, DB::table('song_categories')->count());
        $this->assertSame(3, DB::table('song_song_category')->where('song_id', $song->id)->count());
    }

    // Retour aux thèmes impossible quand deux familles ont une catégorie du même nom (le nom redeviendrait unique) : la
    // migration s'arrête avant tout changement et les liste
    public function test_the_rollback_stops_on_a_name_shared_by_two_families(): void
    {
        DB::table('song_categories')->insert([
            'uuid' => (string) Str::uuid(), 'name' => 'Noël', 'color' => '#123456', 'family' => 'theme', 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $this->categoriesMigration()->down();
            $this->fail('Le retour aux thèmes aurait dû refuser les noms en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Catégories de même nom dans deux familles, à corriger avant le retour aux thèmes : Noël.', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('song_categories'));
        $this->assertSame(25, DB::table('song_categories')->count());
    }

    // Migration des couleurs (KAN-23) : elle ne fusionne pas des thèmes en double, elle s'arrête et les liste
    public function test_the_color_migration_stops_on_duplicate_names(): void
    {
        $this->categoriesMigration()->down();
        $migration = $this->colorMigration();
        $migration->down();
        $this->insertTheme('Toussaint');
        $this->insertTheme('Toussaint');

        try {
            $migration->up();
            $this->fail('La migration aurait dû refuser les thèmes en double.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Thèmes liturgiques en double, à corriger avant de migrer : Toussaint.', $exception->getMessage());
        }
    }

    // Migration des couleurs (KAN-23), rejouée sur des thèmes existants : ceux de départ prennent leur couleur, les autres
    // la couleur par défaut, rien n'est créé en double
    public function test_the_color_migration_colors_existing_themes_without_duplicating_them(): void
    {
        $this->categoriesMigration()->down();
        $migration = $this->colorMigration();
        $migration->down();
        $this->insertTheme('Toussaint');

        $migration->up();

        $this->assertSame(25, DB::table('song_themes')->count());
        $this->assertSame('#c9a227', DB::table('song_themes')->where('name', 'Noël')->value('color'));
        $this->assertSame('#5f6675', DB::table('song_themes')->where('name', 'Toussaint')->value('color'));
    }

    private function categoriesMigration(): Migration
    {
        return require database_path('migrations/2026_12_02_000000_turn_song_themes_into_song_categories.php');
    }

    private function colorMigration(): Migration
    {
        return require database_path('migrations/2026_11_30_000000_add_color_to_song_themes_table.php');
    }

    private function insertTheme(string $name): int
    {
        return DB::table('song_themes')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => $name, 'created_at' => now(), 'updated_at' => now(),]);
    }

    private function themeId(string $name): int
    {
        return DB::table('song_themes')->where('name', $name)->value('id');
    }

    /**
     * @param  list<int>  $themeIds
     */
    private function songWithThemes(string $title, array $themeIds): int
    {
        $songId = DB::table('songs')->insertGetId(['uuid' => (string) Str::uuid(), 'title' => $title, 'created_at' => now(), 'updated_at' => now(),]);

        foreach ($themeIds as $themeId) {
            DB::table('song_song_theme')->insert(['song_id' => $songId, 'song_theme_id' => $themeId,]);
        }

        return $songId;
    }

    /**
     * @return list<int>
     */
    private function categoryIdsOf(int $songId): array
    {
        return DB::table('song_song_category')->where('song_id', $songId)->pluck('song_category_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function category(int $id, array $columns): array
    {
        return (array) DB::table('song_categories')->where('id', $id)->first($columns);
    }
}
