<?php

namespace Tests\Feature\Song;

use App\Actions\Song\CreateLibrettoAction;
use App\Actions\Song\UpdateLibrettoAction;
use App\DTOs\Song\LibrettoDTO;
use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Libretto;
use App\Models\Song;
use App\Models\SongLibretto;
use App\Models\User;
use App\Repositories\LibrettoRepository;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Livrets (KAN-96) : liste pour les trois rôles, dans l'ordre de création ; ajout, modification et suppression par l'admin.
// Supprimer un livret retire les pages de ses chants, les chants restent (décision du cadrage)
class LibrettiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Ordre de création (le premier est celui dont le répertoire montre la page sans livret choisi), avec les chants
    public function test_the_libretti_come_in_the_order_of_their_creation_with_their_songs_count(): void
    {
        $blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $red = Libretto::create(['name' => 'Chants de Noël', 'color' => '#9e1b1b',]);
        $this->page(Song::create(['title' => 'Gloria',]), $blue, 41);
        $this->page(Song::create(['title' => 'Kyrie',]), $blue, 12);
        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/libretti')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $blue->id, 'name' => 'Livret bleu', 'color' => '#3a6fc9', 'songs_count' => 2,],
                ['id' => $red->id, 'name' => 'Chants de Noël', 'color' => '#9e1b1b', 'songs_count' => 0,],
            ],]);
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function readingRoles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    #[DataProvider('readingRoles')]
    public function test_the_three_roles_read_the_libretti(RoleName $role): void
    {
        $this->actingAsRole($role);

        $this->getJson('/api/libretti')->assertOk();
    }

    public function test_an_account_without_role_a_pending_account_and_a_guest_cannot_read_them(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/libretti')->assertForbidden();

        $pending = User::factory()->create(['status' => 'pending',]);
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/libretti')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/libretti')->assertUnauthorized();
    }

    public function test_the_admin_adds_a_libretto(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/libretti', ['name' => 'Livret bleu', 'color' => '#3A6FC9',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Livret bleu')
            ->assertJsonPath('data.color', '#3a6fc9')
            ->assertJsonPath('data.songs_count', 0);

        $this->assertDatabaseHas('libretti', ['id' => $response->json('data.id'), 'name' => 'Livret bleu', 'color' => '#3a6fc9',]);
    }

    public function test_the_admin_modifies_a_libretto_and_its_pages_stay(): void
    {
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $song = Song::create(['title' => 'Gloria',]);
        $this->page($song, $libretto, 41);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/libretti/{$libretto->id}", ['name' => 'Livret bleu (2019)', 'color' => '#1D3566',])
            ->assertOk()
            ->assertJsonPath('data.name', 'Livret bleu (2019)')
            ->assertJsonPath('data.color', '#1d3566')
            ->assertJsonPath('data.songs_count', 1);

        $this->assertSame(41, SongLibretto::where('song_id', $song->id)->value('page'));
    }

    // Suppression (décision du cadrage) : les pages des chants dans ce livret partent avec lui, les chants restent
    public function test_deleting_a_libretto_removes_its_pages_and_keeps_the_songs(): void
    {
        $blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $red = Libretto::create(['name' => 'Livret rouge', 'color' => '#9e1b1b',]);
        $song = Song::create(['title' => 'Gloria',]);
        $this->page($song, $blue, 41);
        $this->page($song, $red, 7);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/libretti/{$blue->id}")->assertNoContent();

        $this->assertModelMissing($blue);
        $this->assertModelExists($song);
        $this->assertSame([$red->id,], SongLibretto::where('song_id', $song->id)->pluck('libretto_id')->all());
    }

    // « livret bleu », « LIVRET BLEU » ou « Livret bléu » ne sont pas d'autres livrets ; à la modification, le livret garde
    // son propre nom, sous une autre casse
    public function test_the_name_is_unique_without_case_or_accents(): void
    {
        $blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $this->actingAsRole(RoleName::Admin);

        foreach (['livret bleu', 'LIVRET BLEU', 'Livret bléu', ' Livret bleu ',] as $name) {
            $this->postJson('/api/libretti', ['name' => $name, 'color' => '#3a6fc9',])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name' => 'Ce livret existe déjà.',]);
        }

        $red = Libretto::create(['name' => 'Livret rouge', 'color' => '#9e1b1b',]);
        $this->putJson("/api/libretti/{$red->id}", ['name' => 'Livret Bleu', 'color' => '#9e1b1b',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce livret existe déjà.',]);
        $this->putJson("/api/libretti/{$blue->id}", ['name' => 'livret Bleu', 'color' => '#3a6fc9',])
            ->assertOk()
            ->assertJsonPath('data.name', 'livret Bleu');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> corps, champ, message
     */
    public static function invalidLibretti(): array
    {
        return [
            'nom absent'          => [['color' => '#3a6fc9',], 'name', 'Le nom du livret est obligatoire.',],
            'nom vide'            => [['name' => '', 'color' => '#3a6fc9',], 'name', 'Le nom du livret est obligatoire.',],
            'nom trop long'       => [['name' => str_repeat('a', 51), 'color' => '#3a6fc9',], 'name', 'Le nom du livret ne peut pas dépasser 50 caractères.',],
            'nom qui est un nombre' => [['name' => 12, 'color' => '#3a6fc9',], 'name', 'Le nom du livret doit être un texte.',],
            'couleur absente'     => [['name' => 'Livret bleu',], 'color', 'La couleur du livret est obligatoire.',],
            'couleur nommée'      => [['name' => 'Livret bleu', 'color' => 'bleu',], 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur courte'      => [['name' => 'Livret bleu', 'color' => '#36c',], 'color', 'La couleur doit être au format #rrggbb.',],
            'couleur avec du CSS' => [['name' => 'Livret bleu', 'color' => '#3a6fc9; background: red',], 'color', 'La couleur doit être au format #rrggbb.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidLibretti')]
    public function test_invalid_fields_are_refused(array $payload, string $field, string $message): void
    {
        $libretto = Libretto::create(['name' => 'Livret rouge', 'color' => '#9e1b1b',]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/libretti', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->putJson("/api/libretti/{$libretto->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(1, Libretto::count());
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function otherRoles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
        ];
    }

    // Seul l'admin écrit, et le 403 passe avant le 404 (la route contrôle le rôle avec la classe)
    #[DataProvider('otherRoles')]
    public function test_only_the_admin_writes_the_libretti(RoleName $role): void
    {
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $this->actingAsRole($role);
        $payload = ['name' => 'Livret vert', 'color' => '#2e7d4f',];

        $this->postJson('/api/libretti', $payload)->assertForbidden();
        $this->putJson("/api/libretti/{$libretto->id}", $payload)->assertForbidden();
        $this->putJson('/api/libretti/999', $payload)->assertForbidden();
        $this->deleteJson("/api/libretti/{$libretto->id}")->assertForbidden();
        $this->deleteJson('/api/libretti/999')->assertForbidden();
        $this->assertSame(['Livret bleu',], Libretto::pluck('name')->all());
    }

    // Un livret inconnu donne un 404, même avec des champs invalides (lu avant la validation) ; un identifiant non numérique
    // ou de plus de 18 chiffres aussi
    public function test_an_unknown_libretto_gives_a_404(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $payload = ['name' => 'Livret vert', 'color' => '#2e7d4f',];

        $this->putJson('/api/libretti/999', $payload)->assertNotFound();
        $this->putJson('/api/libretti/999', ['name' => '', 'color' => 'vert',])->assertNotFound();
        $this->putJson('/api/libretti/abc', $payload)->assertNotFound();
        $this->putJson('/api/libretti/99999999999999999999', $payload)->assertNotFound();
        $this->deleteJson('/api/libretti/999')->assertNotFound();
        $this->deleteJson('/api/libretti/abc')->assertNotFound();
    }

    // Filet de l'index unique : un même nom enregistré par une autre requête entre le contrôle et l'écriture donne un 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $this->actingAsRole(RoleName::Admin);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "libretti_name_unique"');
        $this->partialMock(LibrettoRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });

        $this->postJson('/api/libretti', ['name' => 'Livret vert', 'color' => '#2e7d4f',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce livret existe déjà.',]);
        $this->putJson("/api/libretti/{$libretto->id}", ['name' => 'Livret vert', 'color' => '#2e7d4f',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce livret existe déjà.',]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation du nom ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom' => ['ERROR: duplicate key value violates unique constraint "libretti_name_unique"', true,],
            'SQLite, colonne du nom'   => ['UNIQUE constraint failed: libretti.name', true,],
            'PostgreSQL, uuid'         => ['ERROR: duplicate key value violates unique constraint "libretti_uuid_unique"', false,],
            'SQLite, uuid'             => ['UNIQUE constraint failed: libretti.uuid', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(LibrettoRepository::class)->isNameViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $libretto = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "libretti_uuid_unique"');
        $this->partialMock(LibrettoRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('update')->andThrow($violation);
        });

        try {
            app(CreateLibrettoAction::class)(new LibrettoDTO(id: null, name: 'Livret vert', color: '#2e7d4f'));
            $this->fail('La violation de l\'uuid aurait dû être relancée.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($violation, $exception);
        }

        $this->expectExceptionObject($violation);
        app(UpdateLibrettoAction::class)(new LibrettoDTO(id: $libretto->id, name: 'Livret vert', color: '#2e7d4f'));
    }

    // Un livret supprimé entre la validation d'un chant et son enregistrement : 422 sur `libretti`, rien n'est posé (la
    // transaction de l'enregistrement annule le reste)
    public function test_a_libretto_deleted_before_the_save_is_refused(): void
    {
        $blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $red = Libretto::create(['name' => 'Livret rouge', 'color' => '#9e1b1b',]);
        $song = Song::create(['title' => 'Gloria',]);
        $this->page($song, $blue, 41);
        $redId = $red->id;
        $red->delete();

        try {
            DB::transaction(fn () => app(SongRepository::class)->setLibretti($song, [$blue->id => 12, $redId => 7,]));
            $this->fail('Le livret disparu aurait dû être refusé.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['libretti' => ['Un livret choisi vient d\'être supprimé : rechargez le chant.',],],
                $exception->errors(),
            );
        }

        $this->assertSame([41,], SongLibretto::where('song_id', $song->id)->pluck('page')->all());
    }

    // Sous PostgreSQL, la modification et la suppression verrouillent le livret, et l'enregistrement d'un chant verrouille
    // en lecture ceux où il pose une page : l'un passe avant l'autre, jamais entre les deux
    public function test_the_libretti_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $blue = Libretto::create(['name' => 'Livret bleu', 'color' => '#3a6fc9',]);
        $this->actingAsRole(RoleName::Admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $locked = function (string $lock) use (&$queries): bool {
            $found = array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, 'from "libretti"') && str_contains($sql, $lock),
            );
            $queries = [];

            return $found !== [];
        };

        $this->postJson('/api/songs', [
            'title'    => 'Gloria',
            'sections' => [['type' => 'couplet', 'text' => 'Gloria in excelsis Deo',],],
            'libretti' => [['libretto_id' => $blue->id, 'page' => 41,],],
        ])->assertCreated();
        $this->assertTrue($locked('for share'));

        $this->putJson("/api/libretti/{$blue->id}", ['name' => 'Livret bleu', 'color' => '#3a6fc9',])->assertOk();
        $this->assertTrue($locked('for update'));

        $this->deleteJson("/api/libretti/{$blue->id}")->assertNoContent();
        $this->assertTrue($locked('for update'));
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    private function page(Song $song, Libretto $libretto, int $page): void
    {
        SongLibretto::create(['song_id' => $song->id, 'libretto_id' => $libretto->id, 'page' => $page,]);
    }

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "libretti" ("name") values (?)', [], new Exception($message));
    }
}
