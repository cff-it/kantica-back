<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Song;
use App\Models\SongTheme;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SongReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Thèmes liturgiques des cantiques (KAN-23, US-03) : plusieurs thèmes par cantique, renvoyés par la liste et la fiche,
// filtre `?theme=` du répertoire. L'administration des thèmes eux-mêmes est dans LiturgicalThemesTest
class SongThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_an_admin_adds_a_song_with_several_themes(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload(themes: ['Marial', 'Noël',]))
            ->assertCreated()
            // Dans l'ordre de la liste des thèmes, quel que soit l'ordre envoyé
            ->assertJsonPath('data.themes', [
                ['id' => $this->themeId('Noël'), 'name' => 'Noël', 'color' => '#c9a227',],
                ['id' => $this->themeId('Marial'), 'name' => 'Marial', 'color' => '#6a8fd0',],
            ]);

        $this->assertEqualsCanonicalizing(
            [$this->themeId('Noël'), $this->themeId('Marial'),],
            $this->storedThemeIds($response->json('data.id')),
        );
    }

    public function test_a_song_added_without_themes_has_none(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload())->assertCreated()->assertJsonPath('data.themes', []);

        $this->assertSame([], $this->storedThemeIds($response->json('data.id')));
    }

    // La liste envoyée remplace les thèmes précédents
    public function test_the_themes_sent_replace_the_previous_ones(): void
    {
        $song = $this->songWithThemes(['Avent', 'Marial',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload(themes: ['Noël', 'Marial',]))
            ->assertOk()
            ->assertJsonPath('data.themes.*.name', ['Noël', 'Marial',]);

        $this->assertEqualsCanonicalizing([$this->themeId('Noël'), $this->themeId('Marial'),], $this->storedThemeIds($song->id));
    }

    // Une liste vide ou `null` retire tous les thèmes
    #[DataProvider('noThemes')]
    public function test_an_empty_or_null_list_removes_the_themes(mixed $themeIds): void
    {
        $song = $this->songWithThemes(['Avent',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", [...$this->payload(), 'theme_ids' => $themeIds,])
            ->assertOk()
            ->assertJsonPath('data.themes', []);

        $this->assertSame([], $this->storedThemeIds($song->id));
    }

    public static function noThemes(): array
    {
        return [
            'liste vide' => [[],],
            'null'       => [null,],
        ];
    }

    // Sans `theme_ids`, les thèmes restent ceux du cantique, comme les sections : un client qui ne connaît pas les thèmes (un
    // front d'avant KAN-23 encore en cache) ne les efface pas en modifiant le titre (revue de la PR)
    public function test_an_update_without_the_theme_list_keeps_the_themes(): void
    {
        $song = $this->songWithThemes(['Avent', 'Marial',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload('Gloria in excelsis'))
            ->assertOk()
            ->assertJsonPath('data.title', 'Gloria in excelsis')
            ->assertJsonPath('data.themes.*.name', ['Avent', 'Marial',]);

        $this->assertEqualsCanonicalizing([$this->themeId('Avent'), $this->themeId('Marial'),], $this->storedThemeIds($song->id));
    }

    // Un thème inconnu est refusé et rien n'est enregistré : ni le cantique, ni la modification
    public function test_an_unknown_theme_is_refused_and_nothing_is_saved(): void
    {
        $song = $this->songWithThemes(['Avent',]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', [...$this->payload('Nouveau'), 'theme_ids' => [999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme_ids.0' => 'Ce thème liturgique n\'existe pas.',]);
        $this->putJson("/api/songs/{$song->id}", [...$this->payload('Modifié'), 'theme_ids' => [$this->themeId('Noël'), 999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_ids.1');

        $this->assertDatabaseMissing('songs', ['title' => 'Nouveau',]);
        $this->assertSame('Gloria', $song->fresh()->title);
        $this->assertSame([$this->themeId('Avent'),], $this->storedThemeIds($song->id));
    }

    #[DataProvider('invalidThemes')]
    public function test_invalid_themes_are_refused(mixed $themeIds, string $errorKey, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', [...$this->payload(), 'theme_ids' => $themeIds,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
    }

    public static function invalidThemes(): array
    {
        return [
            'pas une liste'      => ['Noël', 'theme_ids', 'Les thèmes liturgiques doivent être envoyés sous forme de liste.',],
            'pas un identifiant' => [['Noël',], 'theme_ids.0', 'Un thème liturgique est invalide.',],
            'trop de thèmes'     => [range(1, 21), 'theme_ids', 'Un cantique ne peut pas avoir plus de 20 thèmes.',],
        ];
    }

    public function test_the_same_theme_cannot_be_sent_twice(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $noel = $this->themeId('Noël');

        $this->postJson('/api/songs', [...$this->payload(), 'theme_ids' => [$noel, $noel,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme_ids.0' => 'Un thème liturgique ne peut pas apparaître deux fois.',]);
    }

    public function test_a_member_cannot_change_the_themes_of_a_song(): void
    {
        $song = $this->songWithThemes(['Avent',]);
        $this->actingAsRole(RoleName::Member);

        $this->putJson("/api/songs/{$song->id}", $this->payload(themes: ['Noël',]))->assertForbidden();

        $this->assertSame([$this->themeId('Avent'),], $this->storedThemeIds($song->id));
    }

    public function test_the_song_sheet_and_the_list_show_the_themes(): void
    {
        $song = $this->songWithThemes(['Pentecôte', 'Marial',]);
        Song::create(['title' => 'Kyrie',]);
        $this->actingAsRole(RoleName::Member);

        $themes = [
            ['id' => $this->themeId('Pentecôte'), 'name' => 'Pentecôte', 'color' => '#9e1b1b',],
            ['id' => $this->themeId('Marial'), 'name' => 'Marial', 'color' => '#6a8fd0',],
        ];
        $this->getJson("/api/songs/{$song->id}")->assertOk()->assertJsonPath('data.themes', $themes);
        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Gloria')
            ->assertJsonPath('data.0.themes', $themes)
            ->assertJsonPath('data.1.title', 'Kyrie')
            ->assertJsonPath('data.1.themes', []);
    }

    // Le nom et la couleur d'un thème renommé par l'admin suivent sur les cantiques qui l'utilisent
    public function test_a_renamed_theme_follows_on_its_songs(): void
    {
        $song = $this->songWithThemes(['Noël',]);
        SongTheme::where('name', 'Noël')->update(['name' => 'Nativité', 'color' => '#ffd700',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.themes.0.name', 'Nativité')
            ->assertJsonPath('data.themes.0.color', '#ffd700');
    }

    // Filtre du répertoire (pastilles « Avent », « Noël »…) : les cantiques qui ont ce thème, même parmi d'autres.
    // `meta.total` suit le filtre, `songs_count` compte tout le répertoire
    public function test_the_list_is_filtered_by_theme(): void
    {
        $this->songWithThemes(['Noël',], 'Adeste fideles');
        $this->songWithThemes(['Avent',], 'Rorate caeli');
        $this->songWithThemes(['Marial', 'Noël',], 'Minuit, chrétiens');
        Song::create(['title' => 'Sans thème',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?theme='.$this->themeId('Noël'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Adeste fideles', 'Minuit, chrétiens',])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.songs_count', 4);
    }

    public function test_the_theme_filter_and_the_search_add_up(): void
    {
        $this->songWithThemes(['Noël',], 'Adeste fideles');
        $this->songWithThemes(['Noël',], 'Minuit, chrétiens');
        $this->songWithThemes(['Avent',], 'Venez, divin Messie');
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=minuit&theme='.$this->themeId('Noël'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Minuit, chrétiens',]);
        $this->getJson('/api/songs?search=minuit&theme='.$this->themeId('Avent'))
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    // Les liens de pagination gardent le filtre
    public function test_the_pagination_links_keep_the_theme(): void
    {
        foreach (range(1, 21) as $number) {
            $this->songWithThemes(['Avent',], sprintf('Cantique %02d', $number));
        }
        $this->actingAsRole(RoleName::Member);
        $themeId = $this->themeId('Avent');

        $next = $this->getJson("/api/songs?theme={$themeId}")->assertOk()->json('links.next');

        $this->assertStringContainsString("theme={$themeId}", $next);
    }

    public function test_an_unknown_or_invalid_theme_filter_is_refused(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?theme=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme' => 'Ce thème liturgique n\'existe pas.',]);
        $this->getJson('/api/songs?theme=noel')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme' => 'Le thème liturgique est invalide.',]);
    }

    // Les thèmes de toute la liste sont lus en une seule requête, quel que soit le nombre de cantiques
    public function test_the_list_reads_the_themes_in_a_single_query(): void
    {
        $this->songWithThemes(['Noël',], 'Adeste fideles');
        $this->actingAsRole(RoleName::Member);
        $this->getJson('/api/songs')->assertOk();
        $few = $this->listQueryCount();

        foreach (range(1, 15) as $number) {
            $this->songWithThemes($number % 2 === 0 ? ['Noël', 'Marial',] : ['Avent',], "Cantique {$number}");
        }

        $this->assertSame($few, $this->listQueryCount());
    }

    // Jeu de démonstration : le thème de la maquette sur ses 13 cantiques, sans toucher à des thèmes déjà choisis
    public function test_the_demonstration_songs_get_the_theme_of_the_mockup(): void
    {
        $this->songWithThemes(['Avent',], 'Adeste fideles');
        $other = $this->songWithThemes(['Marial',], 'Autre cantique');

        $this->seed(SongReferenceSeeder::class);

        $this->assertSame(['Avent',], $this->themeNames('Adeste fideles'));
        $this->assertSame(['Pentecôte',], $this->themeNames('Veni Creator Spiritus'));
        $this->assertSame(['Noël',], $this->themeNames('Il est né le divin Enfant'));
        $this->assertSame([$this->themeId('Marial'),], $this->storedThemeIds($other->id));
        $this->assertSame(14, DB::table('song_song_theme')->count());
    }

    // Un thème de départ renommé n'est plus trouvé : le cantique de démonstration reste sans thème, sans erreur
    public function test_the_demonstration_songs_skip_a_renamed_theme(): void
    {
        SongTheme::where('name', 'Pentecôte')->update(['name' => 'Esprit Saint',]);

        $this->seed(SongReferenceSeeder::class);

        $this->assertSame([], $this->themeNames('Veni Creator Spiritus'));
        $this->assertSame(['Noël',], $this->themeNames('Adeste fideles'));
    }

    // Correctif du modèle (KAN-23) : l'UUID va dans `uuid`, l'identifiant reste l'entier auto-incrémenté
    public function test_a_theme_keeps_an_integer_id_and_gets_a_uuid(): void
    {
        $theme = SongTheme::create(['name' => 'Toussaint', 'color' => '#ffffff',]);

        $this->assertIsInt($theme->id);
        $this->assertTrue(Str::isUuid($theme->uuid));
    }

    public function test_a_pending_member_cannot_list_songs_by_theme(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/songs?theme='.$this->themeId('Noël'))
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    private function themeId(string $name): int
    {
        return SongTheme::where('name', $name)->value('id');
    }

    /**
     * @param  list<string>  $themes
     */
    private function songWithThemes(array $themes, string $title = 'Gloria'): Song
    {
        $song = Song::create(['title' => $title,]);
        $song->themes()->attach(array_map(fn (string $name) => $this->themeId($name), $themes));

        return $song;
    }

    /**
     * @return list<int>
     */
    private function storedThemeIds(int $songId): array
    {
        return DB::table('song_song_theme')->where('song_id', $songId)->pluck('song_theme_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return list<string>
     */
    private function themeNames(string $title): array
    {
        return Song::where('title', $title)->firstOrFail()->themes->pluck('name')->all();
    }

    /**
     * @param  list<string>  $themes
     */
    private function payload(string $title = 'Gloria', array $themes = []): array
    {
        return [
            'title'    => $title,
            'sections' => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            ...($themes === [] ? [] : ['theme_ids' => array_map(fn (string $name) => $this->themeId($name), $themes),]),
        ];
    }

    private function listQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/songs')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
