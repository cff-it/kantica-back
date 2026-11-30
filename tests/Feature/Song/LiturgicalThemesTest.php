<?php

namespace Tests\Feature\Song;

use App\Actions\Song\CreateLiturgicalThemeAction;
use App\Actions\Song\UpdateLiturgicalThemeAction;
use App\DTOs\Song\CreateLiturgicalThemeDTO;
use App\DTOs\Song\UpdateLiturgicalThemeDTO;
use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\SongTheme;
use App\Models\User;
use App\Repositories\SongThemeRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

// Thèmes liturgiques administrables (KAN-23) : liste pour les trois rôles, ajout et modification (nom unique, couleur
// libre « #rrggbb ») par l'admin, thèmes de départ créés par la migration
class LiturgicalThemesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Les thèmes de départ de la maquette, dans l'ordre de l'année liturgique, avec la couleur relevée sur la maquette
    public function test_the_initial_themes_come_in_the_order_of_the_liturgical_year(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/liturgical-themes')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $this->themeId('Avent'), 'name' => 'Avent', 'color' => '#6b3fa0',],
                ['id' => $this->themeId('Noël'), 'name' => 'Noël', 'color' => '#c9a227',],
                ['id' => $this->themeId('Pâques'), 'name' => 'Pâques', 'color' => '#c9a227',],
                ['id' => $this->themeId('Pentecôte'), 'name' => 'Pentecôte', 'color' => '#9e1b1b',],
                ['id' => $this->themeId('Marial'), 'name' => 'Marial', 'color' => '#6a8fd0',],
            ],]);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_themes(RoleName $role): void
    {
        $this->actingAsRole($role);

        $this->getJson('/api/liturgical-themes')->assertOk()->assertJsonCount(5, 'data');
    }

    public static function roles(): array
    {
        return [
            'admin'      => [RoleName::Admin,],
            'secrétaire' => [RoleName::Secretary,],
            'membre'     => [RoleName::Member,],
        ];
    }

    public function test_the_themes_follow_the_rights_of_the_repertoire(): void
    {
        $this->getJson('/api/liturgical-themes')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/liturgical-themes')->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/liturgical-themes')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    // Un thème ajouté vient après les autres ; le nom est nettoyé des espaces, la couleur rangée en minuscules
    public function test_an_admin_adds_a_theme(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $id = $this->postJson('/api/liturgical-themes', ['name' => '  Carême ', 'color' => '#6B3FA0',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Carême')
            ->assertJsonPath('data.color', '#6b3fa0')
            ->json('data.id');

        $this->assertDatabaseHas('song_themes', ['id' => $id, 'name' => 'Carême', 'color' => '#6b3fa0',]);
        $this->assertTrue(Str::isUuid(SongTheme::findOrFail($id)->uuid));
        $this->getJson('/api/liturgical-themes')->assertJsonPath('data.5.name', 'Carême');
    }

    public function test_an_admin_renames_and_recolors_a_theme(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->themeId('Noël');

        $this->putJson("/api/liturgical-themes/{$id}", ['name' => 'Nativité', 'color' => '#FFD700',])
            ->assertOk()
            ->assertJsonPath('data', ['id' => $id, 'name' => 'Nativité', 'color' => '#ffd700',]);

        $this->assertDatabaseHas('song_themes', ['id' => $id, 'name' => 'Nativité', 'color' => '#ffd700',]);
    }

    // Un thème garde son nom, éventuellement avec une autre casse, mais ne prend pas celui d'un autre
    public function test_a_theme_keeps_its_own_name_but_cannot_take_another_one(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->themeId('Noël');

        $this->putJson("/api/liturgical-themes/{$id}", ['name' => 'NOËL', 'color' => '#c9a227',])
            ->assertOk()
            ->assertJsonPath('data.name', 'NOËL');
        $this->putJson("/api/liturgical-themes/{$id}", ['name' => 'avent', 'color' => '#c9a227',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce thème existe déjà.',]);
    }

    // « noël » est refusé quand « Noël » existe, accents compris (LOWER() de SQLite les ignorerait), comme « Noel » sans
    // accent ou « Noël » écrit avec un tréma combiné (forme Unicode décomposée, revue de la PR)
    #[DataProvider('takenNames')]
    public function test_a_name_already_taken_is_refused_whatever_its_case(string $name): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/liturgical-themes', ['name' => $name, 'color' => '#123456',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce thème existe déjà.',]);

        $this->assertDatabaseCount('song_themes', 5);
    }

    public static function takenNames(): array
    {
        return [
            'même nom'           => ['Noël',],
            'minuscules'         => ['noël',],
            'majuscules accents' => ['PÂQUES',],
            'sans accent'        => ['Noel',],
            'tréma combiné'      => ["Noe\u{0308}l",],
        ];
    }

    #[DataProvider('invalidThemes')]
    public function test_invalid_themes_are_refused(array $payload, string $errorKey, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/liturgical-themes', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);
    }

    public static function invalidThemes(): array
    {
        return [
            'nom absent'          => [['color' => '#123456',], 'name', 'Le nom du thème est obligatoire.',],
            'nom vide'            => [['name' => '   ', 'color' => '#123456',], 'name', 'Le nom du thème est obligatoire.',],
            'nom trop long'       => [['name' => str_repeat('a', 51), 'color' => '#123456',], 'name', 'Le nom du thème ne peut pas dépasser 50 caractères.',],
            'couleur absente'     => [['name' => 'Carême',], 'color', 'La couleur du thème est obligatoire.',],
            'couleur nommée'      => [['name' => 'Carême', 'color' => 'violet',], 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur courte'      => [['name' => 'Carême', 'color' => '#abc',], 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur non hexa'    => [['name' => 'Carême', 'color' => '#12345g',], 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur et un style' => [['name' => 'Carême', 'color' => '#123456; display:none',], 'color', 'La couleur doit être au format #rrggbb.',],
        ];
    }

    #[DataProvider('notAdmins')]
    public function test_only_an_admin_adds_or_changes_a_theme(?RoleName $role): void
    {
        $role === null ? Sanctum::actingAs(User::factory()->create()) : $this->actingAsRole($role);
        $id = $this->themeId('Noël');

        $this->postJson('/api/liturgical-themes', ['name' => 'Carême', 'color' => '#6b3fa0',])->assertForbidden();
        $this->putJson("/api/liturgical-themes/{$id}", ['name' => 'Nativité', 'color' => '#ffd700',])->assertForbidden();
        // 403 avant tout 404 : rien n'est appris sur les identifiants existants
        $this->putJson('/api/liturgical-themes/999', ['name' => 'Nativité', 'color' => '#ffd700',])->assertForbidden();

        $this->assertDatabaseCount('song_themes', 5);
        $this->assertSame('Noël', SongTheme::findOrFail($id)->name);
    }

    public static function notAdmins(): array
    {
        return [
            'secrétaire' => [RoleName::Secretary,],
            'membre'     => [RoleName::Member,],
            'sans rôle'  => [null,],
        ];
    }

    public function test_a_guest_cannot_add_nor_change_a_theme(): void
    {
        $this->postJson('/api/liturgical-themes', ['name' => 'Carême', 'color' => '#6b3fa0',])->assertUnauthorized();
        $this->putJson('/api/liturgical-themes/'.$this->themeId('Noël'), ['name' => 'X', 'color' => '#ffd700',])->assertUnauthorized();
    }

    // Pour l'admin, un thème inconnu donne un 404, même avec des champs invalides (le thème est lu avant la validation)
    public function test_an_unknown_theme_is_not_found(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->putJson('/api/liturgical-themes/999', ['name' => 'Nativité', 'color' => '#ffd700',])->assertNotFound();
        $this->putJson('/api/liturgical-themes/999', ['name' => '', 'color' => 'rouge',])->assertNotFound();
        $this->putJson('/api/liturgical-themes/abc', ['name' => 'Nativité', 'color' => '#ffd700',])->assertNotFound();
        $this->putJson('/api/liturgical-themes/99999999999999999999', ['name' => 'X', 'color' => '#ffd700',])->assertNotFound();
    }

    // Filet de l'index unique : un même nom enregistré par une autre requête entre le contrôle et l'écriture donne un 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "song_themes_name_unique"');
        $this->partialMock(SongThemeRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });

        $this->postJson('/api/liturgical-themes', ['name' => 'Carême', 'color' => '#6b3fa0',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce thème existe déjà.',]);
        $this->putJson('/api/liturgical-themes/'.$this->themeId('Noël'), ['name' => 'Carême', 'color' => '#6b3fa0',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce thème existe déjà.',]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation du nom ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom' => ['ERROR: duplicate key value violates unique constraint "song_themes_name_unique"', true,],
            'SQLite, colonne du nom'   => ['UNIQUE constraint failed: song_themes.name', true,],
            'PostgreSQL, uuid'         => ['ERROR: duplicate key value violates unique constraint "song_themes_uuid_unique"', false,],
            'SQLite, uuid'             => ['UNIQUE constraint failed: song_themes.uuid', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(SongThemeRepository::class)->isNameViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "song_themes_uuid_unique"');
        $this->partialMock(SongThemeRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });

        try {
            app(CreateLiturgicalThemeAction::class)(new CreateLiturgicalThemeDTO(name: 'Carême', color: '#6b3fa0'));
            $this->fail('La violation de l\'uuid aurait dû être relancée.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($violation, $exception);
        }

        $this->expectExceptionObject($violation);
        app(UpdateLiturgicalThemeAction::class)(new UpdateLiturgicalThemeDTO(id: $this->themeId('Noël'), name: 'X', color: '#ffd700'));
    }

    // La migration ne fusionne pas des thèmes en double : elle s'arrête et les liste
    public function test_the_migration_stops_on_duplicate_names(): void
    {
        $migration = $this->migration();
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

    // Rejouée sur des thèmes existants : ceux de départ prennent leur couleur, les autres la couleur par défaut, rien
    // n'est créé en double
    public function test_the_migration_colors_existing_themes_without_duplicating_them(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->insertTheme('Toussaint');

        $migration->up();

        $this->assertDatabaseCount('song_themes', 6);
        $this->assertSame('#c9a227', SongTheme::where('name', 'Noël')->value('color'));
        $this->assertSame('#5f6675', SongTheme::where('name', 'Toussaint')->value('color'));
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

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "song_themes" ("name") values (?)', [], new Exception($message));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_30_000000_add_color_to_song_themes_table.php');
    }

    private function insertTheme(string $name): void
    {
        DB::table('song_themes')->insert(['uuid' => (string) Str::uuid(), 'name' => $name, 'created_at' => now(), 'updated_at' => now(),]);
    }
}
