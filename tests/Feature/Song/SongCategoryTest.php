<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SongReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Catégories des chants (KAN-95, anciens thèmes liturgiques de KAN-23) : plusieurs catégories par chant, dans plusieurs
// familles, renvoyées par la liste et la fiche dans l'ordre de l'écran « Catégories », filtre `?category=` du répertoire.
// L'administration des catégories elles-mêmes est dans SongCategoriesTest, leur migration dans SongCategoriesMigrationTest
class SongCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_an_admin_adds_a_song_with_several_categories(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload(categories: ['Marial', 'Noël',]))
            ->assertCreated()
            // Dans l'ordre de l'écran « Catégories » (temps liturgiques, puis ordinaire, puis thèmes), quel que soit l'ordre
            // envoyé
            ->assertJsonPath('data.categories', [
                ['id' => $this->categoryId('Noël'), 'name' => 'Noël', 'color' => '#c9a227', 'family' => 'season', 'code' => 'christmas',],
                ['id' => $this->categoryId('Marial'), 'name' => 'Marial', 'color' => '#6a8fd0', 'family' => 'theme', 'code' => null,],
            ]);

        $this->assertEqualsCanonicalizing(
            [$this->categoryId('Noël'), $this->categoryId('Marial'),],
            $this->storedCategoryIds($response->json('data.id')),
        );
    }

    // Un chant porte des catégories de plusieurs familles : un temps, un moment de l'ordinaire, un thème
    public function test_a_song_carries_categories_of_several_families_in_the_order_of_the_screen(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(categories: ['Marial', 'Kyrie', 'Avent', 'Entrée',]))
            ->assertCreated()
            ->assertJsonPath('data.categories.*.name', ['Avent', 'Entrée', 'Kyrie', 'Marial',])
            ->assertJsonPath('data.categories.*.family', ['season', 'ordinary', 'ordinary', 'theme',]);
    }

    public function test_a_song_added_without_categories_has_none(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload())->assertCreated()->assertJsonPath('data.categories', []);

        $this->assertSame([], $this->storedCategoryIds($response->json('data.id')));
    }

    // La liste envoyée remplace les catégories précédents
    public function test_the_categories_sent_replace_the_previous_ones(): void
    {
        $song = $this->songWithCategories(['Avent', 'Marial',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload(categories: ['Noël', 'Marial',]))
            ->assertOk()
            ->assertJsonPath('data.categories.*.name', ['Noël', 'Marial',]);

        $this->assertEqualsCanonicalizing([$this->categoryId('Noël'), $this->categoryId('Marial'),], $this->storedCategoryIds($song->id));
    }

    // Une liste vide ou `null` retire tous les catégories
    #[DataProvider('noCategories')]
    public function test_an_empty_or_null_list_removes_the_categories(mixed $categoryIds): void
    {
        $song = $this->songWithCategories(['Avent',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", [...$this->payload(), 'category_ids' => $categoryIds,])
            ->assertOk()
            ->assertJsonPath('data.categories', []);

        $this->assertSame([], $this->storedCategoryIds($song->id));
    }

    public static function noCategories(): array
    {
        return [
            'liste vide' => [[],],
            'null'       => [null,],
        ];
    }

    // Sans `category_ids`, les catégories restent ceux du chant, comme les strophes : un client qui ne connaît pas les catégories (un
    // front d'avant KAN-95 encore en cache) ne les efface pas en modifiant le titre (revue de la PR)
    public function test_an_update_without_the_category_list_keeps_the_categories(): void
    {
        $song = $this->songWithCategories(['Avent', 'Marial',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/songs/{$song->id}", $this->payload('Gloria in excelsis'))
            ->assertOk()
            ->assertJsonPath('data.title', 'Gloria in excelsis')
            ->assertJsonPath('data.categories.*.name', ['Avent', 'Marial',]);

        $this->assertEqualsCanonicalizing([$this->categoryId('Avent'), $this->categoryId('Marial'),], $this->storedCategoryIds($song->id));
    }

    // Un catégorie inconnu est refusé et rien n'est enregistré : ni le chant, ni la modification
    public function test_an_unknown_category_is_refused_and_nothing_is_saved(): void
    {
        $song = $this->songWithCategories(['Avent',]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', [...$this->payload('Nouveau'), 'category_ids' => [999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0' => 'Cette catégorie n\'existe pas.',]);
        $this->putJson("/api/songs/{$song->id}", [...$this->payload('Modifié'), 'category_ids' => [$this->categoryId('Noël'), 999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_ids.1');

        $this->assertDatabaseMissing('songs', ['title' => 'Nouveau',]);
        $this->assertSame('Gloria', $song->fresh()->title);
        $this->assertSame([$this->categoryId('Avent'),], $this->storedCategoryIds($song->id));
    }

    #[DataProvider('invalidCategories')]
    public function test_invalid_categories_are_refused(mixed $categoryIds, string $errorKey, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', [...$this->payload(), 'category_ids' => $categoryIds,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
    }

    public static function invalidCategories(): array
    {
        return [
            'pas une liste'      => ['Noël', 'category_ids', 'Les catégories doivent être envoyées sous forme de liste.',],
            'pas un identifiant' => [['Noël',], 'category_ids.0', 'Une catégorie est invalide.',],
            'trop de catégories'     => [range(1, 21), 'category_ids', 'Un chant ne peut pas avoir plus de 20 catégories.',],
            // Au-delà de 18 chiffres, `exists` comparerait la valeur à une colonne bigint (erreur 500 sous PostgreSQL)
            'identifiant géant'      => [[PHP_INT_MAX,], 'category_ids.0', 'Une catégorie est invalide.',],
            'identifiant hors bigint' => [['99999999999999999999',], 'category_ids.0', 'Une catégorie est invalide.',],
            'identifiant nul'        => [[0,], 'category_ids.0', 'Une catégorie est invalide.',],
        ];
    }

    public function test_the_same_category_cannot_be_sent_twice(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $noel = $this->categoryId('Noël');

        $this->postJson('/api/songs', [...$this->payload(), 'category_ids' => [$noel, $noel,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0' => 'Une catégorie ne peut pas apparaître deux fois.',]);
    }

    public function test_a_member_cannot_change_the_categories_of_a_song(): void
    {
        $song = $this->songWithCategories(['Avent',]);
        $this->actingAsRole(RoleName::Member);

        $this->putJson("/api/songs/{$song->id}", $this->payload(categories: ['Noël',]))->assertForbidden();

        $this->assertSame([$this->categoryId('Avent'),], $this->storedCategoryIds($song->id));
    }

    public function test_the_song_sheet_and_the_list_show_the_categories(): void
    {
        $song = $this->songWithCategories(['Pentecôte', 'Marial',]);
        Song::create(['title' => 'Kyrie',]);
        $this->actingAsRole(RoleName::Member);

        $categories = [
            ['id' => $this->categoryId('Pentecôte'), 'name' => 'Pentecôte', 'color' => '#9e1b1b', 'family' => 'theme', 'code' => null,],
            ['id' => $this->categoryId('Marial'), 'name' => 'Marial', 'color' => '#6a8fd0', 'family' => 'theme', 'code' => null,],
        ];
        $this->getJson("/api/songs/{$song->id}")->assertOk()->assertJsonPath('data.categories', $categories);
        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Gloria')
            ->assertJsonPath('data.0.categories', $categories)
            ->assertJsonPath('data.1.title', 'Kyrie')
            ->assertJsonPath('data.1.categories', []);
    }

    // Le nom et la couleur d'un catégorie renommé par l'admin suivent sur les chants qui l'utilisent
    public function test_a_renamed_category_follows_on_its_songs(): void
    {
        $song = $this->songWithCategories(['Marial',]);
        SongCategory::where('name', 'Marial')->update(['name' => 'Vierge Marie', 'color' => '#ffd700',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.categories.0.name', 'Vierge Marie')
            ->assertJsonPath('data.categories.0.color', '#ffd700');
    }

    // Filtre du répertoire (pastilles « Avent », « Noël »…) : les chants qui ont ce catégorie, même parmi d'autres.
    // `meta.total` suit le filtre, `songs_count` compte tout le répertoire
    public function test_the_list_is_filtered_by_category(): void
    {
        $this->songWithCategories(['Noël',], 'Adeste fideles');
        $this->songWithCategories(['Avent',], 'Rorate caeli');
        $this->songWithCategories(['Marial', 'Noël',], 'Minuit, chrétiens');
        Song::create(['title' => 'Sans catégorie',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?category='.$this->categoryId('Noël'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Adeste fideles', 'Minuit, chrétiens',])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.songs_count', 4);
    }

    public function test_the_category_filter_and_the_search_add_up(): void
    {
        $this->songWithCategories(['Noël',], 'Adeste fideles');
        $this->songWithCategories(['Noël',], 'Minuit, chrétiens');
        $this->songWithCategories(['Avent',], 'Venez, divin Messie');
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?search=minuit&category='.$this->categoryId('Noël'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Minuit, chrétiens',]);
        $this->getJson('/api/songs?search=minuit&category='.$this->categoryId('Avent'))
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    // Les liens de pagination gardent le filtre
    public function test_the_pagination_links_keep_the_category(): void
    {
        foreach (range(1, 21) as $number) {
            $this->songWithCategories(['Avent',], sprintf('Cantique %02d', $number));
        }
        $this->actingAsRole(RoleName::Member);
        $categoryId = $this->categoryId('Avent');

        $next = $this->getJson("/api/songs?category={$categoryId}")->assertOk()->json('links.next');

        $this->assertStringContainsString("category={$categoryId}", $next);
    }

    public function test_an_unknown_or_invalid_category_filter_is_refused(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs?category=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'Cette catégorie n\'existe pas.',]);
        $this->getJson('/api/songs?category=noel')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'La catégorie est invalide.',]);
        // Au-delà de 18 chiffres : 422, pas une erreur 500 sous PostgreSQL
        $this->getJson('/api/songs?category='.PHP_INT_MAX)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'La catégorie est invalide.',]);
        $this->getJson('/api/songs?category=99999999999999999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'La catégorie est invalide.',]);
    }

    // Les catégories de toute la liste sont lus en une seule requête, quel que soit le nombre de chants
    public function test_the_list_reads_the_categories_in_a_single_query(): void
    {
        $this->songWithCategories(['Noël',], 'Adeste fideles');
        $this->actingAsRole(RoleName::Member);
        $this->getJson('/api/songs')->assertOk();
        $few = $this->listQueryCount();

        foreach (range(1, 15) as $number) {
            $this->songWithCategories($number % 2 === 0 ? ['Noël', 'Marial',] : ['Avent',], "Cantique {$number}");
        }

        $this->assertSame($few, $this->listQueryCount());
    }

    // Jeu de démonstration : le catégorie de la maquette sur ses 13 chants, sans toucher à des catégories déjà choisis
    public function test_the_demonstration_songs_get_the_category_of_the_mockup(): void
    {
        $this->songWithCategories(['Avent',], 'Adeste fideles');
        $other = $this->songWithCategories(['Marial',], 'Autre cantique');

        $this->seed(SongReferenceSeeder::class);

        $this->assertSame(['Avent',], $this->categoryNames('Adeste fideles'));
        $this->assertSame(['Pentecôte',], $this->categoryNames('Veni Creator Spiritus'));
        $this->assertSame(['Noël',], $this->categoryNames('Il est né le divin Enfant'));
        $this->assertSame([$this->categoryId('Marial'),], $this->storedCategoryIds($other->id));
        $this->assertSame(14, DB::table('song_song_category')->count());
    }

    // Un catégorie de départ renommé n'est plus trouvé : le chant de démonstration reste sans catégorie, sans erreur
    public function test_the_demonstration_songs_skip_a_renamed_category(): void
    {
        SongCategory::where('name', 'Pentecôte')->update(['name' => 'Esprit Saint',]);

        $this->seed(SongReferenceSeeder::class);

        $this->assertSame([], $this->categoryNames('Veni Creator Spiritus'));
        $this->assertSame(['Noël',], $this->categoryNames('Adeste fideles'));
    }

    // Correctif du modèle (KAN-23) : l'UUID va dans `uuid`, l'identifiant reste l'entier auto-incrémenté
    public function test_a_category_keeps_an_integer_id_and_gets_a_uuid(): void
    {
        $category = SongCategory::create(['name' => 'Toussaint', 'color' => '#ffffff', 'family' => 'theme',]);

        $this->assertIsInt($category->id);
        $this->assertTrue(Str::isUuid($category->uuid));
    }

    public function test_a_pending_member_cannot_list_songs_by_category(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/songs?category='.$this->categoryId('Noël'))
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    private function categoryId(string $name): int
    {
        return SongCategory::where('name', $name)->value('id');
    }

    /**
     * @param  list<string>  $categories
     */
    private function songWithCategories(array $categories, string $title = 'Gloria'): Song
    {
        $song = Song::create(['title' => $title,]);
        $song->categories()->attach(array_map(fn (string $name) => $this->categoryId($name), $categories));

        return $song;
    }

    /**
     * @return list<int>
     */
    private function storedCategoryIds(int $songId): array
    {
        return DB::table('song_song_category')->where('song_id', $songId)->pluck('song_category_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return list<string>
     */
    private function categoryNames(string $title): array
    {
        return Song::where('title', $title)->firstOrFail()->categories->pluck('name')->all();
    }

    /**
     * @param  list<string>  $categories
     */
    private function payload(string $title = 'Gloria', array $categories = []): array
    {
        return [
            'title'    => $title,
            'sections' => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            ...($categories === [] ? [] : ['category_ids' => array_map(fn (string $name) => $this->categoryId($name), $categories),]),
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
