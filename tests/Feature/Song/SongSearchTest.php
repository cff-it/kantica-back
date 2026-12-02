<?php

namespace Tests\Feature\Song;

use App\Actions\Song\RefreshSongSearchAction;
use App\Enums\RoleName;
use App\Models\Song;
use App\Models\User;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

// Recherche du répertoire (KAN-101) : tout ce qui décrit un chant (titre, noms usuels, auteur, cote, page et livret,
// catégories, messe chantée, paroles), sans casse ni accents, tous les mots ; le titre, les noms usuels et la page d'abord,
// puis les autres informations, puis les paroles avec leur extrait ; en SQL, sur un texte normalisé tenu à jour à chaque
// enregistrement
class SongSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleName::Admin->value);
        $this->member = User::factory()->create();
        $this->member->assignRole(RoleName::Member->value);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function fields(): array
    {
        return [
            'titre'                   => ['gloria', ['title',],],
            'nom usuel'               => ['angelis', ['alias',],],
            'page'                    => ['41', ['page',],],
            'auteur sans accent'      => ['gregorien', ['author',],],
            'cote'                    => ['g-08', ['reference',],],
            'catégorie'               => ['louange', ['category',],],
            'livret'                  => ['bleu', ['libretto',],],
            'messe chantée'           => ['anges', ['mass_setting',],],
            'compositeur'             => ['solesmes', ['mass_setting',],],
            'paroles'                 => ['hominibus', ['lyrics',],],
            'mots répartis'           => ['gloria bleu hominibus', ['title', 'libretto', 'lyrics',],],
            'majuscules et accents'   => ['GRÉGORIEN', ['author',],],
        ];
    }

    /**
     * @param  list<string>  $foundIn
     */
    #[DataProvider('fields')]
    public function test_every_field_of_a_song_is_searched(string $search, array $foundIn): void
    {
        $this->gloria();
        $this->song(['title' => 'Kyrie', 'sections' => [['type' => 'couplet', 'text' => 'Kyrie eleison',],],]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search='.urlencode($search))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Gloria',])
            ->assertJsonPath('data.0.match.found_in', $foundIn);
    }

    // Le titre (ou un nom usuel, ou la page) d'abord, puis les autres informations, puis les paroles ; à rang égal, par titre
    public function test_the_title_comes_before_the_details_and_the_lyrics(): void
    {
        $this->song(['title' => 'Gloria', 'sections' => [['type' => 'couplet', 'text' => 'Et in terra pax',],],]);
        $this->song(['title' => 'Agnus Dei', 'author' => 'Pax Christi', 'sections' => [['type' => 'couplet', 'text' => 'Dona nobis',],],]);
        $this->song(['title' => 'Pax tecum', 'sections' => [['type' => 'couplet', 'text' => 'Pax',],],]);
        $this->song(['title' => 'Ubi caritas', 'aliases' => ['Pax et amor',], 'sections' => [['type' => 'couplet', 'text' => 'Deus ibi est',],],]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search=pax')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Pax tecum', 'Ubi caritas', 'Agnus Dei', 'Gloria',])
            ->assertJsonPath('data.*.match.found_in', [['title',], ['alias',], ['author',], ['lyrics',],])
            ->assertJsonPath('data.3.match.excerpt', 'Et in terra pax')
            ->assertJsonPath('data.0.match.excerpt', null);
    }

    // Tous les mots doivent se retrouver, chacun où il veut
    public function test_every_word_must_be_found(): void
    {
        $this->song(['title' => 'Gloria', 'sections' => [['type' => 'couplet', 'text' => 'Et in terra pax',],],]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search=gloria+pax')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/songs?search=gloria+xyz')->assertOk()->assertJsonCount(0, 'data');
    }

    // L'extrait : la ligne de la strophe, réduite à 12 mots autour du mot trouvé, « … » aux coupures, accents gardés
    public function test_the_excerpt_shows_the_words_around_the_term(): void
    {
        $this->song([
            'title'    => 'Gloria',
            'sections' => [
                ['type' => 'couplet', 'text' => "Premier couplet\nsans le mot",],
                [
                    'type' => 'couplet',
                    'text' => 'Gloria in excelsis Deo et in terra pax hominibus bonae voluntatis laudamus te benedicimus te adoramus te',
                ],
            ],
        ]);
        $this->song(['title' => 'Il est né', 'sections' => [['type' => 'refrain', 'text' => "Chantons Noël,\nle divin Enfant",],],]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search=hominibus')
            ->assertOk()
            ->assertJsonPath('data.0.match.excerpt', '… Deo et in terra pax hominibus bonae voluntatis laudamus te benedicimus te …');
        $this->getJson('/api/songs?search=noel')
            ->assertOk()
            ->assertJsonPath('data.0.match.excerpt', 'Chantons Noël,');
    }

    // Un nombre seul trouve la page exacte (41 et non 141) ; un titre qui le contient reste trouvé
    public function test_a_number_finds_the_exact_page(): void
    {
        $blue = $this->libretto('Livret bleu');
        $this->song(['title' => 'Ave Maria', 'libretti' => [['libretto_id' => $blue, 'page' => 41,],],]);
        $this->song(['title' => 'Salve Regina', 'libretti' => [['libretto_id' => $blue, 'page' => 141,],],]);
        $this->song(['title' => 'Psaume 41',]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search=41')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Ave Maria', 'Psaume 41',])
            ->assertJsonPath('data.*.match.found_in', [['page',], ['title',],]);
    }

    // « % » et « _ » sont cherchés tels quels, pas comme jokers de LIKE
    public function test_percent_and_underscore_are_searched_literally(): void
    {
        $this->song(['title' => 'Cent % amour',]);
        $this->song(['title' => 'Chant_final',]);
        $this->song(['title' => 'Gloria',]);

        $this->signIn($this->member);
        $this->getJson('/api/songs?search='.urlencode('%'))->assertOk()->assertJsonPath('data.*.title', ['Cent % amour',]);
        $this->getJson('/api/songs?search=_')->assertOk()->assertJsonPath('data.*.title', ['Chant_final',]);
    }

    // Le texte de recherche suit chaque enregistrement : le chant (titre, strophes), et ce qu'il cite, renommé ou supprimé
    public function test_the_search_text_follows_every_change(): void
    {
        $category = $this->category('Louange');
        $libretto = $this->libretto('Livret bleu');
        $massSetting = $this->massSetting('Messe des anges', 'Solesmes');
        $id = $this->song([
            'title'           => 'Ave Maria',
            'sections'        => [['type' => 'couplet', 'text' => 'Gratia plena',],],
            'category_ids'    => [$category,],
            'libretti'        => [['libretto_id' => $libretto, 'page' => 12,],],
            'mass_setting_id' => $massSetting,
        ]);

        $this->assertFound('louange', 'plena', 'bleu', 'anges', 'solesmes');

        $this->signIn($this->admin);
        $this->putJson("/api/songs/{$id}", ['title' => 'Ave Regina', 'sections' => [['type' => 'couplet', 'text' => 'Caelorum',],],])->assertOk();
        $this->putJson("/api/song-categories/{$category}", ['name' => 'Gratitude', 'color' => '#6a8fd0', 'family' => 'theme',])->assertOk();
        $this->putJson("/api/libretti/{$libretto}", ['name' => 'Livret vert', 'color' => '#2e7d4f',])->assertOk();
        $this->putJson("/api/mass-settings/{$massSetting}", ['name' => 'Messe brève', 'composer' => 'Mozart',])->assertOk();

        $this->assertFound('regina', 'caelorum', 'gratitude', 'vert', 'breve', 'mozart');
        $this->assertNotFound('maria', 'plena', 'louange', 'bleu', 'anges', 'solesmes');

        $this->signIn($this->admin);
        $this->deleteJson("/api/song-categories/{$category}")->assertNoContent();
        $this->deleteJson("/api/libretti/{$libretto}")->assertNoContent();
        $this->deleteJson("/api/mass-settings/{$massSetting}")->assertNoContent();

        $this->assertNotFound('gratitude', 'vert', 'breve', 'mozart');
        $this->assertFound('caelorum');
    }

    // Une écriture faite hors de l'application (script, console) se rattrape par la commande
    public function test_the_command_rebuilds_the_search_text(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $song->sections()->create(['type' => 'couplet', 'position' => 0, 'lyrics' => 'Et in terra pax',]);

        $this->assertNotFound('pax');

        $this->artisan('app:refresh-song-search')
            ->expectsOutput('Texte de recherche recalculé pour 1 chant(s).')
            ->assertSuccessful();

        $this->assertFound('pax');
    }

    // La migration ne fait que créer les colonnes, sans dépendre du code de l'application (revue de la PR) : `app:deploy`
    // remplit le texte des chants qui n'en ont pas encore, sans recalculer les autres à chaque démarrage
    public function test_the_deployment_fills_the_songs_without_search_text(): void
    {
        $this->song(['title' => 'Gloria', 'sections' => [['type' => 'couplet', 'text' => 'Et in terra pax',],],]);
        $migration = require database_path('migrations/2026_12_02_000006_add_search_columns_to_songs_table.php');
        $migration->down();
        $migration->up();
        $this->song(['title' => 'Kyrie', 'sections' => [['type' => 'couplet', 'text' => 'Eleison',],],]);
        DB::table('songs')->where('title', 'Kyrie')->update(['search_lyrics' => 'texte laisse tel quel',]);

        $this->assertNotFound('pax', 'gloria');

        $this->artisan('app:deploy', ['--skip-migrate' => true,])
            ->expectsOutputToContain('Texte de recherche des chants')
            ->assertSuccessful();

        $this->assertFound('pax', 'gloria', 'laisse');
        $this->assertNotFound('eleison');

        $this->artisan('app:refresh-song-search')->assertSuccessful();

        $this->assertFound('eleison');
        $this->assertNotFound('laisse');
    }

    // Un texte calculé, même vide (titre fait d'émojis), n'est pas recalculé à chaque déploiement (revue de la PR) : seul un
    // texte jamais calculé (NULL) l'est
    public function test_the_deployment_skips_a_song_whose_computed_text_is_empty(): void
    {
        $this->song(['title' => '🎵',]);

        $this->assertSame(0, app(RefreshSongSearchAction::class)());
        $this->assertSame(1, app(RefreshSongSearchAction::class)(all: true));
    }

    // Une mise à jour du texte qui échoue après une suppression déjà faite est journalisée, sans erreur pour l'admin (revue
    // de la PR)
    public function test_a_failed_refresh_after_a_deletion_is_logged(): void
    {
        $category = $this->category('Louange');
        $this->song(['title' => 'Gloria', 'category_ids' => [$category,],]);
        $this->partialMock(SongRepository::class, fn ($songs) => $songs->shouldReceive('refreshSearch')->andThrow(new RuntimeException('Verrou indisponible')));
        Log::spy();

        $this->signIn($this->admin);
        $this->deleteJson("/api/song-categories/{$category}")->assertNoContent();

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => str_contains($message, 'app:refresh-song-search') && $context['error'] === 'Verrou indisponible',
        );
    }

    // Une recherche dont il ne reste aucun mot une fois normalisée ne trouve rien, plutôt que tout le répertoire
    public function test_a_search_without_usable_characters_finds_nothing(): void
    {
        $this->song(['title' => 'Gloria',]);

        $this->assertNotFound('🎵🎶');
        $this->signIn($this->member);
        $this->getJson('/api/songs?search='.urlencode('🎵'))->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.songs_count', 1);
    }

    // Un chant lu en partie (`select`) puis enregistré garde son texte : l'observateur ne recalcule que ce qui change et a
    // été lu (revue de la PR)
    public function test_a_partially_loaded_song_keeps_its_search_text(): void
    {
        $id = $this->song(['title' => 'Gloria', 'author' => 'Grégorien', 'aliases' => ['De Angelis',],]);

        Song::query()->select(['id', 'mass_setting_id',])->findOrFail($id)->forceFill(['mass_setting_id' => null,])->save();
        $this->assertFound('gloria', 'gregorien', 'angelis');

        $partial = Song::query()->select(['id', 'title',])->findOrFail($id);
        $partial->title = 'Gloria in excelsis';
        $partial->save();

        $this->assertFound('excelsis', 'gregorien', 'angelis');
    }

    // Seuls les 10 premiers mots distincts comptent (revue de la PR) : un onzième est ignoré, un mot répété compte une fois
    public function test_only_the_first_ten_distinct_words_count(): void
    {
        $this->song(['title' => 'Gloria in excelsis Deo et in terra pax hominibus bonae voluntatis',]);

        $this->assertFound('gloria in in excelsis deo et terra pax hominibus bonae voluntatis xyz');
        $this->assertNotFound('xyz gloria');
    }

    // Sous PostgreSQL, la mise à jour du texte verrouille les chants avant de les relire (revue de la PR) : un chant enregistré
    // au même moment passe avant ou après, et son texte n'est pas écrasé par un calcul fait sur ses anciennes strophes
    public function test_the_refresh_locks_the_songs_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $category = $this->category('Louange');
        $this->song(['title' => 'Gloria', 'category_ids' => [$category,],]);
        $this->signIn($this->admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson("/api/song-categories/{$category}", ['name' => 'Gratitude', 'color' => '#6a8fd0', 'family' => 'theme',])->assertOk();

        $this->assertNotEmpty(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "songs"') && str_contains($sql, 'for update')));
    }

    // Le nombre de requêtes ne dépend pas du nombre de lignes, même trouvées par leurs paroles
    public function test_the_query_count_does_not_depend_on_the_rows(): void
    {
        $this->song(['title' => 'Gloria', 'sections' => [['type' => 'couplet', 'text' => 'Pax',],],]);
        $one = $this->searchQueryCount('pax');

        foreach (range(1, 4) as $index) {
            $this->song(['title' => 'Chant '.$index, 'sections' => [['type' => 'couplet', 'text' => 'Pax '.$index,],],]);
        }

        $this->assertSame($one, $this->searchQueryCount('pax'));
    }

    private function assertFound(string ...$searches): void
    {
        $this->signIn($this->member);

        foreach ($searches as $search) {
            $this->getJson('/api/songs?search='.urlencode($search))->assertOk()->assertJsonCount(1, 'data');
        }
    }

    private function assertNotFound(string ...$searches): void
    {
        $this->signIn($this->member);

        foreach ($searches as $search) {
            $this->getJson('/api/songs?search='.urlencode($search))->assertOk()->assertJsonCount(0, 'data');
        }
    }

    // « Gloria » : un champ de chaque sorte, chacun avec un mot à lui
    private function gloria(): void
    {
        $this->song([
            'title'           => 'Gloria',
            'author'          => 'Grégorien',
            'reference'       => 'G-08',
            'aliases'         => ['De Angelis',],
            'sections'        => [['type' => 'couplet', 'text' => 'Et in terra pax hominibus',],],
            'category_ids'    => [$this->category('Louange'),],
            'libretti'        => [['libretto_id' => $this->libretto('Livret bleu'), 'page' => 41,],],
            'mass_setting_id' => $this->massSetting('Messe des anges', 'Solesmes'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function song(array $payload): int
    {
        $this->signIn($this->admin);

        return $this->postJson('/api/songs', [
            'sections' => [['type' => 'couplet', 'text' => 'Texte',],],
            ...$payload,
        ])->assertCreated()->json('data.id');
    }

    private function category(string $name): int
    {
        $this->signIn($this->admin);

        return $this->postJson('/api/song-categories', ['name' => $name, 'color' => '#6a8fd0', 'family' => 'theme',])
            ->assertCreated()
            ->json('data.id');
    }

    private function libretto(string $name): int
    {
        $this->signIn($this->admin);

        return $this->postJson('/api/libretti', ['name' => $name, 'color' => '#3a6fc9',])->assertCreated()->json('data.id');
    }

    private function massSetting(string $name, string $composer): int
    {
        $this->signIn($this->admin);

        return $this->postJson('/api/mass-settings', ['name' => $name, 'composer' => $composer,])->assertCreated()->json('data.id');
    }

    private function signIn(User $user): void
    {
        Sanctum::actingAs($user);
    }

    private function searchQueryCount(string $search): int
    {
        $this->signIn($this->member);
        $this->getJson('/api/songs?search='.$search)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/songs?search='.$search)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
