<?php

namespace Tests\Feature\Song;

use App\DTOs\Song\ListSongsDTO;
use App\Enums\RoleName;
use App\Models\SongCategory;
use App\Models\SongScore;
use App\Models\User;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Filtres du répertoire (KAN-102, fenêtre « Filtrer ») : plusieurs catégories (« ou » dans une famille, « et » entre
// familles, décision du cadrage), livret, messe chantée, avec une partition visible, avec un lien YouTube ; cumulés entre eux
// et avec la recherche
class SongFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleName::Admin->value);
        $this->member = User::factory()->create();
        $this->member->assignRole(RoleName::Member->value);
    }

    // Deux catégories de la même famille (deux temps) : les chants de l'une ou de l'autre
    public function test_categories_of_one_family_widen_the_list(): void
    {
        $this->song('Il est né', ['Noël',]);
        $this->song('Venez, divin Messie', ['Avent',]);
        $this->song('Parce que tu es venu', ['Carême',]);

        $this->assertTitles(['categories' => $this->ids('Noël', 'Avent'),], ['Il est né', 'Venez, divin Messie',]);
    }

    // Deux familles (un temps, un moment de l'ordinaire) : les chants qui ont les deux ; dans chaque famille, l'une ou l'autre
    public function test_categories_of_different_families_narrow_the_list(): void
    {
        $this->song('Adeste fideles', ['Noël', 'Entrée',]);
        $this->song('Douce nuit', ['Noël', 'Communion',]);
        $this->song('Venez, divin Messie', ['Avent', 'Entrée',]);

        $this->assertTitles(['categories' => $this->ids('Noël', 'Entrée'),], ['Adeste fideles',]);
        $this->assertTitles(['categories' => $this->ids('Noël', 'Avent', 'Entrée'),], ['Adeste fideles', 'Venez, divin Messie',]);
        $this->assertTitles(['categories' => $this->ids('Noël', 'Entrée', 'Communion'),], ['Adeste fideles', 'Douce nuit',]);
    }

    // L'ancien paramètre (un écran d'avant KAN-102) reste lu, ajouté à la liste
    public function test_the_former_category_parameter_still_works(): void
    {
        $this->song('Adeste fideles', ['Noël', 'Entrée',]);
        $this->song('Douce nuit', ['Noël', 'Communion',]);

        $this->assertTitles(['category' => $this->ids('Noël')[0],], ['Adeste fideles', 'Douce nuit',]);
        $this->assertTitles(['category' => $this->ids('Noël')[0], 'categories' => $this->ids('Entrée'),], ['Adeste fideles',]);
    }

    // « Avec partition » : une partition visible ; une partition masquée ne compte pas
    public function test_with_score_keeps_the_songs_with_a_visible_score(): void
    {
        $this->score($this->song('Gloria'), false);
        $this->score($this->song('Kyrie'), true);
        $this->song('Sanctus');

        $this->assertTitles(['with_score' => 1,], ['Gloria',]);
        $this->assertTitles(['with_score' => 0,], ['Gloria', 'Kyrie', 'Sanctus',]);
    }

    // « Avec vidéo » : un lien YouTube ; un autre lien ne compte pas
    public function test_with_video_keeps_the_songs_with_a_youtube_link(): void
    {
        $this->song('Gloria', [], ['links' => [['url' => 'https://www.youtube.com/watch?v=gloria',],],]);
        $this->song('Kyrie', [], ['links' => [['url' => 'https://partitions.example.org/kyrie',],],]);
        $this->song('Sanctus');

        $this->assertTitles(['with_video' => 1,], ['Gloria',]);
    }

    // Les filtres se cumulent entre eux et avec la recherche et le livret choisi
    public function test_the_filters_combine(): void
    {
        $this->signIn($this->admin);
        $blue = $this->postJson('/api/libretti', ['name' => 'Livret bleu', 'color' => '#3a6fc9',])->json('data.id');
        $gloria = $this->song('Gloria', ['Noël',], ['libretti' => [['libretto_id' => $blue, 'page' => 2,],], 'links' => [['url' => 'https://youtu.be/a',],],]);
        $this->score($gloria, false);
        $this->song('Gloria in excelsis', ['Noël',], ['libretti' => [['libretto_id' => $blue, 'page' => 1,],],]);
        $this->song('Gloria de Lourdes', ['Pâques',], ['links' => [['url' => 'https://youtu.be/b',],],]);

        $this->assertTitles(['search' => 'gloria', 'categories' => $this->ids('Noël'), 'libretto' => $blue,], ['Gloria in excelsis', 'Gloria',]);
        $this->assertTitles(['search' => 'gloria', 'with_video' => 1,], ['Gloria', 'Gloria de Lourdes',]);
        $this->assertTitles(['search' => 'gloria', 'with_video' => 1, 'with_score' => 1, 'categories' => $this->ids('Noël'),], ['Gloria',]);
    }

    /**
     * @return array<string, array{0: callable(self): array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'pas une liste'      => [fn () => ['categories' => 'Noël',], 'categories', 'Les catégories doivent être envoyées sous forme de liste.',],
            'trop de catégories' => [fn () => ['categories' => SongCategory::query()->orderBy('id')->limit(21)->pluck('id')->all(),], 'categories', 'On ne peut pas filtrer sur plus de 20 catégories.',],
            'catégorie inconnue' => [fn () => ['categories' => [999999,],], 'categories', 'Une catégorie choisie n\'existe pas.',],
            '20 avec l\'ancien paramètre' => [
                fn () => [
                    'categories' => SongCategory::query()->orderBy('id')->limit(20)->pluck('id')->all(),
                    'category'   => SongCategory::query()->orderBy('id')->skip(20)->value('id'),
                ],
                'categories',
                'On ne peut pas filtrer sur plus de 20 catégories.',
            ],
            'catégorie en texte' => [fn () => ['categories' => ['noel',],], 'categories.0', 'Une catégorie choisie est invalide.',],
            'catégorie en double' => [fn (self $test) => ['categories' => [...$test->ids('Noël'), ...$test->ids('Noël'),],], 'categories.1', 'Une catégorie est choisie deux fois.',],
            'partition invalide' => [fn () => ['with_score' => 'oui',], 'with_score', 'Le filtre « Avec partition » doit valoir 0 ou 1.',],
            'vidéo invalide'     => [fn () => ['with_video' => 'oui',], 'with_video', 'Le filtre « Avec vidéo » doit valoir 0 ou 1.',],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_refused(callable $filters, string $field, string $message): void
    {
        $this->signIn($this->member);

        $this->getJson('/api/songs?'.http_build_query($filters($this)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    // Une catégorie supprimée entre la validation et la lecture ne trouve aucun chant, plutôt que tout le répertoire (revue
    // de la PR)
    public function test_a_category_deleted_meanwhile_finds_nothing(): void
    {
        $this->song('Il est né', ['Noël',]);

        $page = app(SongRepository::class)->pageForList([], new ListSongsDTO(search: null, page: 1, categoryIds: [999999,]), 20);

        $this->assertSame(0, $page->total());
    }

    // Le nombre de requêtes ne dépend pas du nombre de lignes ni de catégories choisies
    public function test_the_query_count_does_not_depend_on_the_rows(): void
    {
        $filters = ['categories' => $this->ids('Noël', 'Avent', 'Entrée'), 'with_score' => 1, 'with_video' => 1,];
        $this->withMedia($this->song('Chant 0', ['Noël', 'Entrée',]));
        $one = $this->listQueryCount($filters);

        foreach (range(1, 4) as $index) {
            $this->withMedia($this->song('Chant '.$index, ['Avent', 'Entrée',]));
        }

        $this->assertSame($one, $this->listQueryCount($filters));
    }

    /**
     * @return list<int>
     */
    public function ids(string ...$names): array
    {
        return array_map(fn (string $name) => (int) SongCategory::query()->where('name', $name)->value('id'), $names);
    }

    /**
     * @param  list<string>  $categories
     * @param  array<string, mixed>  $payload
     */
    private function song(string $title, array $categories = [], array $payload = []): int
    {
        $this->signIn($this->admin);

        return $this->postJson('/api/songs', [
            'title'        => $title,
            'sections'     => [['type' => 'couplet', 'text' => 'Texte',],],
            'category_ids' => $this->ids(...$categories),
            ...$payload,
        ])->assertCreated()->json('data.id');
    }

    private function score(int $songId, bool $masked): void
    {
        SongScore::create([
            'song_id'       => $songId,
            'original_name' => 'partition.pdf',
            'path'          => 'scores/'.$songId.'/'.uniqid().'.pdf',
            'mime'          => 'application/pdf',
            'size'          => 10,
            'is_masked'     => $masked,
        ]);
    }

    private function withMedia(int $songId): void
    {
        $this->score($songId, false);
        $this->signIn($this->admin);
        $this->putJson("/api/songs/{$songId}", ['title' => 'Chant '.$songId, 'links' => [['url' => 'https://youtu.be/'.$songId,],],])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $titles
     */
    private function assertTitles(array $filters, array $titles): void
    {
        $this->signIn($this->member);

        $this->getJson('/api/songs?'.http_build_query($filters))->assertOk()->assertJsonPath('data.*.title', $titles);
    }

    private function signIn(User $user): void
    {
        Sanctum::actingAs($user);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQueryCount(array $filters): int
    {
        $this->signIn($this->member);
        $this->getJson('/api/songs?'.http_build_query($filters))->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/songs?'.http_build_query($filters))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
