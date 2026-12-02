<?php

namespace Tests\Feature\Song;

use App\Actions\Song\CreateSongCategoryAction;
use App\Actions\Song\UpdateSongCategoryAction;
use App\DTOs\Song\SongCategoryDTO;
use App\Enums\RoleName;
use App\Enums\SongCategoryFamily;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\User;
use App\Repositories\SongCategoryRepository;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Catégories de chants (KAN-95) : liste par famille pour les trois rôles ; ajout, modification et suppression des
// catégories de l'ordinaire de la liturgie et des thèmes par l'admin ; les temps liturgiques, fixes, ne se touchent pas
class SongCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private const array SCREEN_ORDER = [
        'Avent', 'Noël', 'Carême', 'Pâques', 'Temps ordinaire',
        'Entrée', 'Kyrie', 'Gloria', 'Psaume', 'Acclamation', 'Credo', 'Prière universelle', 'Quête', 'Offertoire', 'Sanctus',
        'Anamnèse', 'Pater noster', 'Paix', 'Agnus Dei', 'Communion', 'Action de grâce', 'Envoi',
        'Pentecôte', 'Marial',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Les temps liturgiques dans l'ordre de l'année, l'ordinaire dans l'ordre de la messe, puis les thèmes
    public function test_the_categories_come_by_family_in_the_order_of_the_screen(): void
    {
        $this->actingAsRole(RoleName::Member);

        $response = $this->getJson('/api/song-categories')->assertOk();

        $this->assertSame(self::SCREEN_ORDER, $response->json('data.*.name'));
        $this->assertSame(
            [...array_fill(0, 5, 'season'), ...array_fill(0, 17, 'ordinary'), 'theme', 'theme',],
            $response->json('data.*.family'),
        );
        $response
            ->assertJsonPath('data.0', [
                'id' => $this->categoryId('Avent'), 'name' => 'Avent', 'color' => '#6b3fa0', 'family' => 'season',
                'code' => 'advent', 'songs_count' => 0,
            ])
            ->assertJsonPath('data.4.code', 'ordinary')
            ->assertJsonPath('data.4.color', '#2e7d4f')
            ->assertJsonPath('data.5.code', null)
            ->assertJsonPath('data.5.color', '#3a6fc9');
    }

    // Le nombre de chants de chaque catégorie, que l'écran annonce avant une suppression
    public function test_each_category_counts_its_songs(): void
    {
        $gloria = Song::create(['title' => 'Gloria',]);
        $gloria->categories()->attach([$this->categoryId('Marial'), $this->categoryId('Noël'),]);
        Song::create(['title' => 'Ave Maria',])->categories()->attach($this->categoryId('Marial'));
        $this->actingAsRole(RoleName::Member);

        $categories = collect($this->getJson('/api/song-categories')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(2, $categories['Marial']['songs_count']);
        $this->assertSame(1, $categories['Noël']['songs_count']);
        $this->assertSame(0, $categories['Kyrie']['songs_count']);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_categories(RoleName $role): void
    {
        $this->actingAsRole($role);

        $this->getJson('/api/song-categories')->assertOk()->assertJsonCount(24, 'data');
    }

    public static function roles(): array
    {
        return [
            'admin'      => [RoleName::Admin,],
            'secrétaire' => [RoleName::Secretary,],
            'membre'     => [RoleName::Member,],
        ];
    }

    public function test_the_categories_follow_the_rights_of_the_repertoire(): void
    {
        $this->getJson('/api/song-categories')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/song-categories')->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/song-categories')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    // Une catégorie ajoutée vient après les autres de sa famille ; nom nettoyé des espaces, couleur en minuscules
    public function test_an_admin_adds_a_theme_and_an_ordinary_category(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $id = $this->postJson('/api/song-categories', ['name' => '  Toussaint ', 'color' => '#ABCDEF', 'family' => 'theme',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Toussaint')
            ->assertJsonPath('data.color', '#abcdef')
            ->assertJsonPath('data.family', 'theme')
            ->assertJsonPath('data.code', null)
            ->assertJsonPath('data.songs_count', 0)
            ->json('data.id');
        $this->postJson('/api/song-categories', ['name' => 'Lucernaire', 'color' => '#123456', 'family' => 'ordinary',])
            ->assertCreated()
            ->assertJsonPath('data.family', 'ordinary');

        $this->assertTrue(Str::isUuid(SongCategory::findOrFail($id)->uuid));
        $names = $this->getJson('/api/song-categories')->json('data.*.name');
        $this->assertSame('Lucernaire', $names[22]);
        $this->assertSame('Toussaint', $names[25]);
    }

    // Les temps liturgiques forment une liste fixe : on n'en ajoute pas
    public function test_a_season_cannot_be_added(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/song-categories', ['name' => 'Fête', 'color' => '#123456', 'family' => 'season',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['family' => 'La famille doit être l\'ordinaire de la liturgie ou un thème.',]);

        $this->assertDatabaseCount('song_categories', 24);
    }

    // Nom, couleur et famille : un thème passe dans l'ordinaire avec ses chants
    public function test_an_admin_renames_recolors_and_reclasses_a_category(): void
    {
        $song = Song::create(['title' => 'Ave Maria',]);
        $id = $this->categoryId('Marial');
        $song->categories()->attach($id);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/song-categories/{$id}", ['name' => 'Vierge Marie', 'color' => '#FFD700', 'family' => 'ordinary',])
            ->assertOk()
            ->assertJsonPath('data', [
                'id' => $id, 'name' => 'Vierge Marie', 'color' => '#ffd700', 'family' => 'ordinary', 'code' => null,
                'songs_count' => 1,
            ]);

        $this->assertSame(['Vierge Marie',], $song->fresh()->categories->pluck('name')->all());
    }

    // Un temps liturgique ne se modifie pas : ni son nom, ni sa couleur, ni sa famille
    public function test_a_season_cannot_be_changed(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->categoryId('Avent');

        $this->putJson("/api/song-categories/{$id}", ['name' => 'Avent', 'color' => '#000000', 'family' => 'theme',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'Un temps liturgique ne se modifie pas.',]);

        $avent = SongCategory::findOrFail($id);
        $this->assertSame('#6b3fa0', $avent->color);
        $this->assertSame(SongCategoryFamily::Season, $avent->family);
        $this->assertSame('advent', $avent->code);
    }

    // Une catégorie garde son nom, éventuellement avec une autre casse, mais ne prend pas celui d'une autre de sa famille
    public function test_a_category_keeps_its_own_name_but_cannot_take_another_one(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->categoryId('Marial');

        $this->putJson("/api/song-categories/{$id}", ['name' => 'MARIAL', 'color' => '#6a8fd0', 'family' => 'theme',])
            ->assertOk()
            ->assertJsonPath('data.name', 'MARIAL');
        $this->putJson("/api/song-categories/{$id}", ['name' => 'pentecôte', 'color' => '#6a8fd0', 'family' => 'theme',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette catégorie existe déjà dans cette famille.',]);
        // Reclassé dans l'ordinaire, il ne peut pas y prendre le nom d'un moment existant
        $this->putJson("/api/song-categories/{$id}", ['name' => 'Kyrie', 'color' => '#6a8fd0', 'family' => 'ordinary',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette catégorie existe déjà dans cette famille.',]);
    }

    // « kyrie » est refusé dans l'ordinaire quand « Kyrie » y existe, accents compris (LOWER() de SQLite les ignorerait),
    // sans accent ou avec un accent combiné (forme Unicode décomposée)
    #[DataProvider('takenNames')]
    public function test_a_name_already_taken_in_the_family_is_refused_whatever_its_case(string $name): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/song-categories', ['name' => $name, 'color' => '#123456', 'family' => 'ordinary',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette catégorie existe déjà dans cette famille.',]);

        $this->assertDatabaseCount('song_categories', 24);
    }

    public static function takenNames(): array
    {
        return [
            'même nom'           => ['Kyrie',],
            'minuscules'         => ['kyrie',],
            'majuscules accents' => ['ENTRÉE',],
            'sans accent'        => ['Entree',],
            'accent combiné'     => ["Entre\u{0301}e",],
        ];
    }

    // Le même nom reste permis dans une autre famille (un thème « Communion » à côté du moment de l'ordinaire)
    public function test_the_same_name_is_allowed_in_another_family(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/song-categories', ['name' => 'Communion', 'color' => '#123456', 'family' => 'theme',])
            ->assertCreated()
            ->assertJsonPath('data.family', 'theme');

        $this->assertSame(2, SongCategory::where('name', 'Communion')->count());
    }

    // Supprimée, la catégorie disparaît des chants qui la portaient ; le reste ne change pas
    public function test_an_admin_deletes_a_category_and_its_songs_lose_it(): void
    {
        $song = Song::create(['title' => 'Ave Maria',]);
        $song->categories()->attach([$this->categoryId('Marial'), $this->categoryId('Avent'),]);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson('/api/song-categories/'.$this->categoryId('Marial'))->assertNoContent();

        $this->assertDatabaseMissing('song_categories', ['name' => 'Marial',]);
        $this->assertSame(['Avent',], $song->fresh()->categories->pluck('name')->all());
        $this->assertSame(1, DB::table('song_song_category')->count());
        $this->assertDatabaseHas('songs', ['id' => $song->id,]);
    }

    public function test_a_season_cannot_be_deleted(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson('/api/song-categories/'.$this->categoryId('Avent'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'Un temps liturgique ne se supprime pas.',]);

        $this->assertDatabaseHas('song_categories', ['name' => 'Avent', 'family' => 'season',]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidCategories')]
    public function test_invalid_categories_are_refused(array $payload, string $errorKey, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/song-categories', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
    }

    public static function invalidCategories(): array
    {
        $theme = ['family' => 'theme',];

        return [
            'nom absent'          => [['color' => '#123456',] + $theme, 'name', 'Le nom de la catégorie est obligatoire.',],
            'nom vide'            => [['name' => '   ', 'color' => '#123456',] + $theme, 'name', 'Le nom de la catégorie est obligatoire.',],
            'nom non textuel'     => [['name' => ['Toussaint',], 'color' => '#123456',] + $theme, 'name', 'Le nom de la catégorie doit être un texte.',],
            'nom trop long'       => [['name' => str_repeat('a', 51), 'color' => '#123456',] + $theme, 'name', 'Le nom de la catégorie ne peut pas dépasser 50 caractères.',],
            'couleur absente'     => [['name' => 'Toussaint',] + $theme, 'color', 'La couleur de la catégorie est obligatoire.',],
            'couleur nommée'      => [['name' => 'Toussaint', 'color' => 'violet',] + $theme, 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur courte'      => [['name' => 'Toussaint', 'color' => '#abc',] + $theme, 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur et un style' => [['name' => 'Toussaint', 'color' => '#123456; display:none',] + $theme, 'color', 'La couleur doit être au format #rrggbb.',],
            'famille absente'     => [['name' => 'Toussaint', 'color' => '#123456',], 'family', 'La famille de la catégorie est obligatoire.',],
            'famille inconnue'    => [['name' => 'Toussaint', 'color' => '#123456', 'family' => 'fete',], 'family', 'La famille doit être l\'ordinaire de la liturgie ou un thème.',],
        ];
    }

    #[DataProvider('notAdmins')]
    public function test_only_an_admin_adds_changes_or_deletes_a_category(?RoleName $role): void
    {
        $role === null ? Sanctum::actingAs(User::factory()->create()) : $this->actingAsRole($role);
        $id = $this->categoryId('Marial');
        $payload = ['name' => 'Vierge Marie', 'color' => '#ffd700', 'family' => 'theme',];

        $this->postJson('/api/song-categories', $payload)->assertForbidden();
        $this->putJson("/api/song-categories/{$id}", $payload)->assertForbidden();
        $this->deleteJson("/api/song-categories/{$id}")->assertForbidden();
        // 403 avant tout 404 : rien n'est appris sur les identifiants existants
        $this->putJson('/api/song-categories/999', $payload)->assertForbidden();
        $this->deleteJson('/api/song-categories/999')->assertForbidden();

        $this->assertDatabaseCount('song_categories', 24);
        $this->assertSame('Marial', SongCategory::findOrFail($id)->name);
    }

    public static function notAdmins(): array
    {
        return [
            'secrétaire' => [RoleName::Secretary,],
            'membre'     => [RoleName::Member,],
            'sans rôle'  => [null,],
        ];
    }

    public function test_a_guest_cannot_add_change_nor_delete_a_category(): void
    {
        $id = $this->categoryId('Marial');

        $this->postJson('/api/song-categories', ['name' => 'X', 'color' => '#ffd700', 'family' => 'theme',])->assertUnauthorized();
        $this->putJson("/api/song-categories/{$id}", ['name' => 'X', 'color' => '#ffd700', 'family' => 'theme',])->assertUnauthorized();
        $this->deleteJson("/api/song-categories/{$id}")->assertUnauthorized();
    }

    // Pour l'admin, une catégorie inconnue donne un 404, même avec des champs invalides (elle est lue avant la validation)
    public function test_an_unknown_category_is_not_found(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $payload = ['name' => 'Vierge Marie', 'color' => '#ffd700', 'family' => 'theme',];

        $this->putJson('/api/song-categories/999', $payload)->assertNotFound();
        $this->putJson('/api/song-categories/999', ['name' => '', 'color' => 'rouge',])->assertNotFound();
        $this->putJson('/api/song-categories/abc', $payload)->assertNotFound();
        $this->putJson('/api/song-categories/99999999999999999999', $payload)->assertNotFound();
        $this->deleteJson('/api/song-categories/999')->assertNotFound();
        $this->deleteJson('/api/song-categories/abc')->assertNotFound();
    }

    // Filet de l'index unique : un même nom enregistré dans la famille par une autre requête entre le contrôle et
    // l'écriture donne un 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "song_categories_family_name_unique"');
        $this->partialMock(SongCategoryRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });

        $this->postJson('/api/song-categories', ['name' => 'Toussaint', 'color' => '#6b3fa0', 'family' => 'theme',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette catégorie existe déjà dans cette famille.',]);
        $this->putJson('/api/song-categories/'.$this->categoryId('Marial'), ['name' => 'Toussaint', 'color' => '#6b3fa0', 'family' => 'theme',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette catégorie existe déjà dans cette famille.',]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation du nom ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom'   => ['ERROR: duplicate key value violates unique constraint "song_categories_family_name_unique"', true,],
            'SQLite, colonnes du nom'    => ['UNIQUE constraint failed: song_categories.family, song_categories.name', true,],
            'PostgreSQL, uuid'           => ['ERROR: duplicate key value violates unique constraint "song_themes_uuid_unique"', false,],
            'SQLite, uuid'               => ['UNIQUE constraint failed: song_categories.uuid', false,],
            'PostgreSQL, code d\'un temps' => ['ERROR: duplicate key value violates unique constraint "song_categories_code_unique"', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(SongCategoryRepository::class)->isNameViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "song_themes_uuid_unique"');
        $this->partialMock(SongCategoryRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });
        $dto = new SongCategoryDTO(id: null, name: 'Toussaint', color: '#6b3fa0', family: SongCategoryFamily::Theme);

        try {
            app(CreateSongCategoryAction::class)($dto);
            $this->fail('La violation de l\'uuid aurait dû être relancée.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($violation, $exception);
        }

        $this->expectExceptionObject($violation);
        app(UpdateSongCategoryAction::class)(
            new SongCategoryDTO(id: $this->categoryId('Marial'), name: 'X', color: '#ffd700', family: SongCategoryFamily::Theme),
        );
    }

    // Une catégorie supprimée entre la validation d'un chant et son enregistrement : 422 sur `category_ids`, rien n'est
    // posé (la transaction de l'enregistrement annule le reste), plutôt qu'un chant enregistré sans elle à l'insu du client
    public function test_a_category_deleted_before_the_save_is_refused(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $song->categories()->attach($this->categoryId('Noël'));
        $marial = $this->categoryId('Marial');
        SongCategory::whereKey($marial)->delete();

        try {
            DB::transaction(fn () => app(SongRepository::class)->setCategories($song, [$marial, $this->categoryId('Avent'),]));
            $this->fail('La catégorie disparue aurait dû être refusée.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['category_ids' => ['Une catégorie choisie vient d\'être supprimée : rechargez le chant.',],],
                $exception->errors(),
            );
        }

        $this->assertSame(['Noël',], $song->fresh()->categories->pluck('name')->all());
    }

    // Sous PostgreSQL, la suppression verrouille la catégorie, et l'enregistrement d'un chant verrouille en lecture celles
    // qu'il pose : l'un passe avant l'autre, jamais entre les deux
    public function test_the_categories_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $this->actingAsRole(RoleName::Admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $locked = function (string $lock) use (&$queries): bool {
            $found = array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, 'from "song_categories"') && str_contains($sql, $lock),
            );
            $queries = [];

            return $found !== [];
        };

        $this->postJson('/api/songs', [
            'title'        => 'Gloria',
            'sections'     => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            'category_ids' => [$this->categoryId('Avent'),],
        ])->assertCreated();
        $this->assertTrue($locked('for share'));

        $this->putJson('/api/song-categories/'.$this->categoryId('Pentecôte'), ['name' => 'Pentecôte', 'color' => '#9e1b1b', 'family' => 'theme',])
            ->assertOk();
        $this->assertTrue($locked('for update'));

        $this->deleteJson('/api/song-categories/'.$this->categoryId('Marial'))->assertNoContent();
        $this->assertTrue($locked('for update'));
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

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "song_categories" ("name") values (?)', [], new Exception($message));
    }
}
