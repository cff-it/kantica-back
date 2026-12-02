<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\Libretto;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\SongLibretto;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Pages d'un chant dans les livrets (KAN-96) : saisies avec le chant (`libretti: [{libretto_id, page}]`), renvoyées par la
// liste, la fiche, l'ajout et la modification ; livret choisi au-dessus du répertoire (`?libretto=`, liste triée par page) ;
// un nombre seul dans la recherche trouve les chants de cette page
class SongLibrettiTest extends TestCase
{
    use RefreshDatabase;

    private Libretto $blue;

    private Libretto $red;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $this->red = Libretto::create(['name' => 'Livret rouge', 'color' => '#9e1b1b',]);
    }

    // Les livrets d'un chant, dans l'ordre de leur création, chacun avec la page du chant
    public function test_the_admin_adds_a_song_with_its_pages(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload([
            ['libretto_id' => $this->red->id, 'page' => 7,],
            ['libretto_id' => $this->blue->id, 'page' => 41,],
        ]))->assertCreated();

        $response->assertJsonPath('data.libretti', [
            ['id' => $this->blue->id, 'name' => 'Livret bleu', 'color' => '#3a6fc9', 'page' => 41,],
            ['id' => $this->red->id, 'name' => 'Livret rouge', 'color' => '#9e1b1b', 'page' => 7,],
        ]);
        $this->assertSame(2, SongLibretto::where('song_id', $response->json('data.id'))->count());
    }

    // La liste remplace les pages : une page changée, un livret retiré, un autre ajouté
    public function test_the_pages_are_replaced_on_update(): void
    {
        $green = Libretto::create(['name' => 'Livret vert', 'color' => '#2e7d4f',]);
        $song = $this->song('Gloria', [$this->blue->id => 41, $this->red->id => 7,]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload([
            ['libretto_id' => $this->blue->id, 'page' => 42,],
            ['libretto_id' => $green->id, 'page' => 3,],
        ]))
            ->assertOk()
            ->assertJsonPath('data.libretti.*.name', ['Livret bleu', 'Livret vert',])
            ->assertJsonPath('data.libretti.*.page', [42, 3,]);
    }

    // Sans `libretti`, les pages restent ; `[]` ou `null` les retirent toutes
    public function test_the_pages_stay_without_the_key_and_go_with_an_empty_list(): void
    {
        $song = $this->song('Gloria', [$this->blue->id => 41,]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Gloria in excelsis',])
            ->assertOk()
            ->assertJsonPath('data.libretti.*.page', [41,]);

        $this->putJson("/api/songs/{$song->id}", $this->payload([]))
            ->assertOk()
            ->assertJsonPath('data.libretti', []);

        $this->song('Kyrie', [$this->blue->id => 12,]);
        $kyrie = Song::where('title', 'Kyrie')->firstOrFail();
        $this->putJson("/api/songs/{$kyrie->id}", $this->payload(null, 'Kyrie'))
            ->assertOk()
            ->assertJsonPath('data.libretti', []);
    }

    // Une page renvoyée telle quelle n'est pas réécrite : seules les pages changées le sont (revue de la PR)
    public function test_an_unchanged_page_is_not_written_again(): void
    {
        $song = $this->song('Gloria', [$this->blue->id => 41, $this->red->id => 7,]);
        $before = SongLibretto::where('libretto_id', $this->blue->id)->value('updated_at');
        $this->travel(1)->hours();
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload([
            ['libretto_id' => $this->blue->id, 'page' => 41,],
            ['libretto_id' => $this->red->id, 'page' => 8,],
        ]))->assertOk();

        $this->assertEquals($before, SongLibretto::where('libretto_id', $this->blue->id)->value('updated_at'));
        $this->assertSame(8, SongLibretto::where('libretto_id', $this->red->id)->value('page'));
    }

    // Plusieurs chants peuvent partager une page (décision du cadrage)
    public function test_two_songs_can_share_a_page(): void
    {
        $this->song('Gloria', [$this->blue->id => 41,]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload([['libretto_id' => $this->blue->id, 'page' => 41,],], 'Kyrie'))
            ->assertCreated();

        $this->assertSame(2, SongLibretto::where('libretto_id', $this->blue->id)->where('page', 41)->count());
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}> livrets envoyés, champ, message
     */
    public static function invalidPages(): array
    {
        return [
            'pas une liste'      => ['bleu', 'libretti', 'Les livrets doivent être envoyés sous forme de liste.',],
            'élément invalide'   => [['bleu',], 'libretti.0', 'Un livret est invalide.',],
            'page absente'       => [[['libretto_id' => 'BLUE',],], 'libretti.0.page', 'La page est obligatoire.',],
            'page nulle'         => [[['libretto_id' => 'BLUE', 'page' => 0,],], 'libretti.0.page', 'La page doit être comprise entre 1 et 9999.',],
            'page trop grande'   => [[['libretto_id' => 'BLUE', 'page' => 10000,],], 'libretti.0.page', 'La page doit être comprise entre 1 et 9999.',],
            'page décimale'      => [[['libretto_id' => 'BLUE', 'page' => 1.5,],], 'libretti.0.page', 'La page doit être un nombre entier.',],
            'page en lettres'    => [[['libretto_id' => 'BLUE', 'page' => 'quarante',],], 'libretti.0.page', 'La page doit être un nombre entier.',],
            'livret absent'      => [[['page' => 41,],], 'libretti.0.libretto_id', 'Le livret est obligatoire.',],
            'livret inconnu'     => [[['libretto_id' => 999, 'page' => 41,],], 'libretti.0.libretto_id', 'Ce livret n\'existe pas.',],
            'livret trop grand'  => [[['libretto_id' => 99999999999999999999, 'page' => 41,],], 'libretti.0.libretto_id', 'Le livret est invalide.',],
            'livret en double'   => [[['libretto_id' => 'BLUE', 'page' => 41,], ['libretto_id' => 'BLUE', 'page' => 42,],], 'libretti.1.libretto_id', 'Un chant n\'a qu\'une page par livret.',],
            'trop de livrets'    => [array_fill(0, 21, ['libretto_id' => 'BLUE', 'page' => 1,]), 'libretti', 'Un chant ne peut pas être dans plus de 20 livrets.',],
        ];
    }

    #[DataProvider('invalidPages')]
    public function test_invalid_pages_are_refused(mixed $libretti, string $field, string $message): void
    {
        $song = $this->song('Gloria', [$this->red->id => 7,]);
        $this->actingAsRole(RoleName::Admin);
        $libretti = $this->withBlueId($libretti);

        $this->postJson('/api/songs', $this->payload($libretti, 'Kyrie'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->putJson("/api/songs/{$song->id}", $this->payload($libretti))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame(1, Song::count());
        $this->assertSame([7,], SongLibretto::where('song_id', $song->id)->pluck('page')->all());
    }

    // Chaque ligne du répertoire porte ses livrets et ses pages, dans l'ordre des livrets
    public function test_each_row_of_the_list_carries_its_pages(): void
    {
        $this->song('Gloria', [$this->red->id => 7, $this->blue->id => 41,]);
        $this->song('Kyrie', []);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.0.libretti', [
                ['id' => $this->blue->id, 'name' => 'Livret bleu', 'color' => '#3a6fc9', 'page' => 41,],
                ['id' => $this->red->id, 'name' => 'Livret rouge', 'color' => '#9e1b1b', 'page' => 7,],
            ])
            ->assertJsonPath('data.1.libretti', []);
    }

    // Livret choisi : ses chants seulement, par page, puis par titre sur une même page ; `meta.songs_count` compte tout
    public function test_a_chosen_libretto_lists_its_songs_by_page(): void
    {
        $this->song('Sanctus', [$this->blue->id => 41,]);
        $this->song('Agnus Dei', [$this->blue->id => 41,]);
        $this->song('Gloria', [$this->blue->id => 12, $this->red->id => 90,]);
        $this->song('Kyrie', [$this->blue->id => 3,]);
        $this->song('Ave Maria', [$this->red->id => 1,]);
        $this->song('Credo', []);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs?libretto={$this->blue->id}")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Kyrie', 'Gloria', 'Agnus Dei', 'Sanctus',])
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.songs_count', 6);

        $this->getJson("/api/songs?libretto={$this->red->id}")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Ave Maria', 'Gloria',]);
    }

    public function test_the_libretto_filter_adds_to_the_category_and_the_search(): void
    {
        $christmas = SongCategory::where('name', 'Noël')->value('id');
        $this->song('Il est né', [$this->blue->id => 50,])->categories()->attach($christmas);
        $this->song('Les anges dans nos campagnes', [$this->blue->id => 51,])->categories()->attach($christmas);
        $this->song('Minuit chrétiens', [$this->red->id => 52,])->categories()->attach($christmas);
        $this->song('Gloria', [$this->blue->id => 12,]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs?libretto={$this->blue->id}&category={$christmas}")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Il est né', 'Les anges dans nos campagnes',]);

        $this->getJson("/api/songs?libretto={$this->blue->id}&category={$christmas}&search=anges")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Les anges dans nos campagnes',]);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidLibrettoFilters(): array
    {
        return [
            'inconnu'      => [999, 'Ce livret n\'existe pas.',],
            'en lettres'   => ['bleu', 'Le livret est invalide.',],
            'zéro'         => [0, 'Le livret est invalide.',],
            'trop grand'   => ['99999999999999999999', 'Le livret est invalide.',],
        ];
    }

    #[DataProvider('invalidLibrettoFilters')]
    public function test_an_invalid_libretto_filter_is_refused(mixed $libretto, string $message): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?libretto='.$libretto)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['libretto' => $message,]);
    }

    // Un nombre seul trouve les chants de cette page, exactement (41 et non 141 ni 4), dans n'importe quel livret ; les
    // titres qui contiennent ce nombre restent trouvés
    public function test_a_number_alone_finds_the_songs_of_that_page(): void
    {
        $this->song('Gloria', [$this->blue->id => 41,]);
        $this->song('Kyrie', [$this->red->id => 41,]);
        $this->song('Sanctus', [$this->blue->id => 141,]);
        $this->song('Agnus Dei', [$this->blue->id => 4,]);
        $this->song('Psaume 41', []);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=41')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Gloria', 'Kyrie', 'Psaume 41',]);

        $this->getJson('/api/songs?search=041')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Gloria', 'Kyrie',]);
    }

    // Avec un livret choisi, la page cherchée est celle de ce livret
    public function test_with_a_chosen_libretto_the_number_is_a_page_of_that_libretto(): void
    {
        $this->song('Gloria', [$this->blue->id => 41,]);
        $this->song('Kyrie', [$this->blue->id => 12, $this->red->id => 41,]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs?libretto={$this->blue->id}&search=41")
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Gloria',]);
    }

    // La fiche montre toutes les pages, avec la cote
    public function test_the_song_shows_all_its_pages(): void
    {
        $song = $this->song('Gloria', [$this->red->id => 7, $this->blue->id => 41,]);
        $song->update(['reference' => 'A 12-34',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.reference', 'A 12-34')
            ->assertJsonPath('data.libretti.*.name', ['Livret bleu', 'Livret rouge',])
            ->assertJsonPath('data.libretti.*.page', [41, 7,]);
    }

    // Supprimer un chant retire ses pages (clé étrangère en cascade)
    public function test_deleting_a_song_removes_its_pages(): void
    {
        $song = $this->song('Gloria', [$this->blue->id => 41,]);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/songs/{$song->id}")->assertNoContent();

        $this->assertSame(0, SongLibretto::count());
        $this->assertModelExists($this->blue);
    }

    // Les livrets de tous les chants de la liste sont lus en une requête : leur nombre ne change pas le nombre de requêtes
    public function test_the_list_reads_the_pages_in_a_constant_number_of_queries(): void
    {
        $this->song('Gloria', [$this->blue->id => 41,]);
        $this->actingAsRole(RoleName::Member);
        // Premier appel : les rôles et permissions du compte sont lus puis gardés en cache
        $this->listQueryCount();
        $few = $this->listQueryCount();

        foreach (range(1, 5) as $index) {
            $this->song('Chant '.$index, [$this->blue->id => $index, $this->red->id => $index + 10,]);
        }

        $this->assertSame($few, $this->listQueryCount());
    }

    /**
     * @param  array<int, int>  $pages  page par identifiant de livret
     */
    private function song(string $title, array $pages): Song
    {
        $song = Song::create(['title' => $title,]);

        foreach ($pages as $librettoId => $page) {
            SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $librettoId, 'page' => $page,]);
        }

        return $song;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(mixed $libretti, string $title = 'Gloria'): array
    {
        return [
            'title'    => $title,
            'sections' => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            'libretti' => $libretti,
        ];
    }

    // Les jeux de données sont statiques : « BLUE » y tient la place de l'identifiant du livret bleu
    private function withBlueId(mixed $libretti): mixed
    {
        if (!is_array($libretti)) {
            return $libretti;
        }

        return array_map(
            fn (mixed $entry) => is_array($entry) && ($entry['libretto_id'] ?? null) === 'BLUE'
                ? [...$entry, 'libretto_id' => $this->blue->id,]
                : $entry,
            $libretti,
        );
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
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
