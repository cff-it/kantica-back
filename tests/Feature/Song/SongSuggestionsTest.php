<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\SongCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Suggestions du choix d'un chant (KAN-108) : avec la catégorie de l'ordinaire de l'élément et le temps de la messe, les
// chants qui ont les deux viennent d'abord, puis ceux qui ont l'un des deux, puis le reste ; les thèmes ne comptent pas.
// Avec une recherche, son ordre passe d'abord. Chaque ligne dit si le chant est suggéré
class SongSuggestionsTest extends TestCase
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
        // Thème de départ (KAN-23, gardé par KAN-95)
        SongCategory::query()->firstOrCreate(['family' => 'theme', 'name' => 'Marial',], ['color' => '#6a8fd0',]);
    }

    public function test_the_suggested_songs_come_first(): void
    {
        $this->song('Zéro', ['Marial',]);
        $this->song('Kyrie de Noël', ['Kyrie', 'Noël',]);
        $this->song('Rorate', ['Avent',]);
        $this->song('Kyrie de l\'Avent', ['Kyrie', 'Avent',]);
        $this->song('Kyrie simple', ['Kyrie',]);
        $this->song('Alléluia', []);

        $rows = $this->list(['suggest_category' => $this->id('Kyrie'), 'suggest_season' => 'advent',]);

        $this->assertSame(
            ['Kyrie de l\'Avent', 'Kyrie de Noël', 'Kyrie simple', 'Rorate', 'Alléluia', 'Zéro',],
            array_column($rows, 'title'),
        );
        $this->assertSame([true, true, true, true, false, false,], array_column($rows, 'suggested'));
    }

    // Un élément sans catégorie : le temps seul fait la suggestion ; sans contexte, l'ordre du répertoire et rien de suggéré
    public function test_the_season_alone_or_no_context(): void
    {
        $this->song('Kyrie de l\'Avent', ['Kyrie', 'Avent',]);
        $this->song('Alléluia', []);
        $this->song('Rorate', ['Avent',]);

        $this->assertSame(
            ['Kyrie de l\'Avent', 'Rorate', 'Alléluia',],
            array_column($this->list(['suggest_season' => 'advent',]), 'title'),
        );
        $rows = $this->list([]);
        $this->assertSame(['Alléluia', 'Kyrie de l\'Avent', 'Rorate',], array_column($rows, 'title'));
        $this->assertSame([false, false, false,], array_column($rows, 'suggested'));
    }

    // Avec une recherche, son rang d'abord (titre avant auteur), puis les suggestions ; rien n'est retiré du répertoire
    public function test_the_search_order_comes_first(): void
    {
        $this->song('Agneau de Dieu', ['Kyrie', 'Avent',], ['author' => 'Messe des pèlerins',]);
        $this->song('Messe des anges', []);
        $this->song('Messe de l\'Avent', ['Avent',]);
        $this->song('Sanctus', ['Kyrie', 'Avent',]);

        $rows = $this->list(['search' => 'messe', 'suggest_category' => $this->id('Kyrie'), 'suggest_season' => 'advent',]);

        $this->assertSame(['Messe de l\'Avent', 'Messe des anges', 'Agneau de Dieu',], array_column($rows, 'title'));
        $this->assertSame([true, false, true,], array_column($rows, 'suggested'));
    }

    // Les suggestions se cumulent avec les filtres (livret, catégories) et la pagination
    public function test_the_suggestions_combine_with_the_filters(): void
    {
        $this->song('Kyrie de l\'Avent', ['Kyrie', 'Avent',]);
        $this->song('Kyrie simple', ['Kyrie',]);
        $this->song('Venez', ['Avent', 'Entrée',]);

        $this->assertSame(
            ['Venez',],
            array_column($this->list(['categories' => [$this->id('Entrée'),], 'suggest_category' => $this->id('Kyrie'), 'suggest_season' => 'advent',]), 'title'),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidContexts(): array
    {
        return [
            'catégorie inconnue' => [['suggest_category' => 999999,], 'suggest_category', 'La catégorie de l\'élément n\'existe pas dans l\'ordinaire de la liturgie.',],
            'catégorie en texte' => [['suggest_category' => 'kyrie',], 'suggest_category', 'La catégorie de l\'élément n\'existe pas dans l\'ordinaire de la liturgie.',],
            'temps inconnu'      => [['suggest_season' => 'printemps',], 'suggest_season', 'Le temps liturgique doit être l\'Avent, Noël, le Carême, Pâques ou le Temps ordinaire.',],
        ];
    }

    #[DataProvider('invalidContexts')]
    public function test_an_invalid_context_is_refused(array $filters, string $field, string $message): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/songs?'.http_build_query($filters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    // Un thème n'est pas une catégorie d'élément : refusé
    public function test_a_theme_is_not_an_element_category(): void
    {
        Sanctum::actingAs($this->member);

        $this->getJson('/api/songs?suggest_category='.$this->id('Marial'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['suggest_category',]);
    }

    // Un temps dont la catégorie est introuvable (base abîmée) : ignoré, sans erreur, et journalisé ; la catégorie de
    // l'élément suggère toujours (revue de la PR)
    public function test_a_season_without_its_category_is_ignored(): void
    {
        $this->song('Kyrie de l\'Avent', ['Kyrie', 'Avent',]);
        $this->song('Rorate', ['Avent',]);
        $this->song('Alléluia', []);
        SongCategory::query()->where('family', 'season')->where('code', 'advent')->update(['code' => null,]);
        Log::spy();

        $rows = $this->list(['suggest_category' => $this->id('Kyrie'), 'suggest_season' => 'advent',]);

        $this->assertSame(['Kyrie de l\'Avent', 'Alléluia', 'Rorate',], array_column($rows, 'title'));
        $this->assertSame([true, false, false,], array_column($rows, 'suggested'));
        Log::shouldHaveReceived('warning')->once();
    }

    // Les suggestions ajoutent des requêtes fixes (le temps, puis des sous-requêtes) : leur nombre ne dépend pas du nombre de
    // chants (revue de la PR)
    public function test_the_query_count_does_not_depend_on_the_songs(): void
    {
        $filters = ['suggest_category' => $this->id('Kyrie'), 'suggest_season' => 'advent',];
        $this->song('Kyrie de l\'Avent', ['Kyrie', 'Avent',]);
        $before = $this->listQueryCount($filters);

        foreach (range(1, 8) as $number) {
            $this->song("Chant {$number}", $number % 2 === 0 ? ['Kyrie',] : ['Avent',]);
        }

        $this->assertSame($before, $this->listQueryCount($filters));
    }

    /**
     * @param  list<string>  $categories
     * @param  array<string, mixed>  $payload
     */
    private function song(string $title, array $categories, array $payload = []): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/songs', [
            'title'        => $title,
            'sections'     => [['type' => 'couplet', 'text' => 'Texte',],],
            'category_ids' => array_map(fn (string $name) => $this->id($name), $categories),
            ...$payload,
        ])->assertCreated();
    }

    private function id(string $name): int
    {
        return SongCategory::query()->where('name', $name)->value('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function list(array $filters): array
    {
        Sanctum::actingAs($this->member);

        return $this->getJson('/api/songs?'.http_build_query($filters))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQueryCount(array $filters): int
    {
        $this->list($filters);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->list($filters);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
