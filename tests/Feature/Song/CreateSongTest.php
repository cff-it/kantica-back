<?php

namespace Tests\Feature\Song;

use App\Actions\Song\CreateSongAction;
use App\Actions\Song\UpdateSongAction;
use App\DTOs\Song\CreateSongDTO;
use App\DTOs\Song\UpdateSongDTO;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Song;
use App\Models\User;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// KAN-13 (US-01) : ajout d'un cantique (titre, auteur, référence, notes), POST /api/songs, admin seulement. Les droits
// sont testés par SaveSongAuthorizationTest, les sections par SongSectionsTest : ici, les champs du cantique lui-même et
// l'unicité de la référence (« la référence fait foi », à l'ajout comme à la modification)
class CreateSongTest extends TestCase
{
    use RefreshDatabase;

    private const string REFERENCE_TAKEN = 'Cette cote est déjà utilisée par un autre chant.';

    // Un cantique a au moins une section (KAN-13) : ce qu'il faut pour qu'un ajout soit valide
    private const array SECTIONS = [['type' => 'couplet', 'text' => 'Gloire à Dieu',],];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        Sanctum::actingAs($user);
    }

    /**
     * @param  array<string, mixed>  $fields  champs du cantique, en plus d'un titre et d'une section valides
     * @return array<string, mixed>
     */
    private function payload(array $fields = []): array
    {
        return array_merge(['title' => 'Gloria', 'sections' => self::SECTIONS,], $fields);
    }

    // Cantique déjà enregistré, avec la section que lui impose KAN-13
    private function song(string $title, ?string $reference = null): Song
    {
        $song = Song::create(['title' => $title, 'reference' => $reference,]);
        $song->sections()->create(['type' => SectionType::Verse, 'lyrics' => 'Un', 'position' => 0,]);

        return $song;
    }

    public function test_an_admin_creates_a_song_with_all_its_fields(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload([
            'title'     => 'Il est né le divin Enfant',
            'author'    => 'Traditionnel',
            'reference' => '041',
            'notes'     => 'À chanter à Noël',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Il est né le divin Enfant')
            ->assertJsonPath('data.author', 'Traditionnel')
            ->assertJsonPath('data.reference', '041')
            ->assertJsonPath('data.notes', 'À chanter à Noël')
            ->assertJsonCount(1, 'data.sections')
            ->assertJsonStructure(['data' => ['id', 'uuid', 'title', 'author', 'reference', 'notes', 'sections', 'created_at', 'updated_at',],]);

        $this->assertTrue(Str::isUuid($response->json('data.uuid')));
        $this->assertDatabaseHas('songs', [
            'id'        => $response->json('data.id'),
            'title'     => 'Il est né le divin Enfant',
            'author'    => 'Traditionnel',
            'reference' => '041',
            'notes'     => 'À chanter à Noël',
        ]);
        $this->assertDatabaseCount('songs', 1);
        $this->assertDatabaseCount('song_sections', 1);
    }

    // Seuls le titre et une section sont obligatoires : ni auteur, ni référence, ni notes
    public function test_only_the_title_and_a_section_are_required(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.title', 'Gloria')
            ->assertJsonPath('data.author', null)
            ->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.notes', null);

        $this->assertDatabaseHas('songs', ['title' => 'Gloria', 'author' => null, 'reference' => null, 'notes' => null,]);
    }

    // Champs vides du formulaire : une chaîne vide est lue comme absente (ConvertEmptyStringsToNull)
    public function test_empty_optional_fields_are_stored_as_null(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(['author' => '', 'reference' => '', 'notes' => '',]))
            ->assertCreated()
            ->assertJsonPath('data.author', null)
            ->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.notes', null);

        $this->assertDatabaseHas('songs', ['title' => 'Gloria', 'author' => null, 'reference' => null, 'notes' => null,]);
    }

    // Espaces autour des valeurs saisies retirés (TrimStrings) ; ceux du milieu du titre sont conservés
    public function test_the_values_are_trimmed(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(['title' => '  Il est né  ', 'author' => ' Traditionnel ', 'reference' => ' 041 ',]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Il est né')
            ->assertJsonPath('data.author', 'Traditionnel')
            ->assertJsonPath('data.reference', '041');
    }

    public function test_the_accents_and_ligatures_are_kept(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(['title' => 'Cœur de Jésus, Æterna Christi munera', 'author' => 'Ô Père',]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Cœur de Jésus, Æterna Christi munera');

        $this->assertDatabaseHas('songs', ['title' => 'Cœur de Jésus, Æterna Christi munera', 'author' => 'Ô Père',]);
    }

    // ── Validation ──────────────────────────────────────────────────────────

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidFields(): array
    {
        $sections = ['sections' => self::SECTIONS,];

        return [
            'titre absent'                    => [$sections, 'title', 'Le titre est obligatoire.',],
            'titre null'                      => [['title' => null,] + $sections, 'title', 'Le titre est obligatoire.',],
            'titre vide'                      => [['title' => '',] + $sections, 'title', 'Le titre est obligatoire.',],
            'titre de seuls espaces'          => [['title' => '   ',] + $sections, 'title', 'Le titre est obligatoire.',],
            'titre qui n\'est pas un texte'   => [['title' => ['Gloria',],] + $sections, 'title', 'Le titre doit être un texte.',],
            'titre de 256 caractères'         => [['title' => str_repeat('a', 256),] + $sections, 'title', 'Le titre ne peut pas dépasser 255 caractères.',],
            'auteur qui n\'est pas un texte'  => [['title' => 'Gloria', 'author' => ['Anonyme',],] + $sections, 'author', 'L\'auteur doit être un texte.',],
            'auteur de 256 caractères'        => [['title' => 'Gloria', 'author' => str_repeat('a', 256),] + $sections, 'author', 'L\'auteur ne peut pas dépasser 255 caractères.',],
            'cote qui n\'est pas un texte'    => [['title' => 'Gloria', 'reference' => ['041',],] + $sections, 'reference', 'La cote doit être un texte.',],
            'cote de 51 caractères'           => [['title' => 'Gloria', 'reference' => str_repeat('1', 51),] + $sections, 'reference', 'La cote ne peut pas dépasser 50 caractères.',],
            'notes qui ne sont pas un texte'  => [['title' => 'Gloria', 'notes' => ['À chanter',],] + $sections, 'notes', 'Les notes doivent être un texte.',],
            'notes de 2001 caractères'        => [['title' => 'Gloria', 'notes' => str_repeat('a', 2001),] + $sections, 'notes', 'Les notes ne peuvent pas dépasser 2000 caractères.',],
            'texte de strophe non textuel'    => [['title' => 'Gloria', 'sections' => [['type' => 'couplet', 'text' => ['Gloria',],],],], 'sections.0.text', 'Le texte de la strophe est invalide.',],
            'strophe qui n\'est pas un objet' => [['title' => 'Gloria', 'sections' => ['Gloria',],], 'sections.0', 'Une strophe est invalide.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_refused_and_nothing_is_saved(array $payload, string $errorKey, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        // Message en français, dans le vocabulaire de la chorale (KAN-94), jamais celui de Laravel en anglais
        $this->postJson('/api/songs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey => $message,]);

        $this->assertDatabaseCount('songs', 0);
        $this->assertDatabaseCount('song_sections', 0);
    }

    // Bornes incluses : le dernier caractère permis est accepté
    public function test_the_maximum_lengths_are_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload([
            'title'     => str_repeat('a', 255),
            'author'    => str_repeat('b', 255),
            'reference' => str_repeat('1', 50),
            'notes'     => str_repeat('c', 2000),
        ]))->assertCreated();

        $this->assertDatabaseCount('songs', 1);
    }

    // ── Référence unique (KAN-13 : « la référence fait foi ») ───────────────

    public function test_a_reference_already_used_is_refused(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->song('Il est né le divin Enfant', '041');

        $this->postJson('/api/songs', $this->payload(['title' => 'Autre cantique', 'reference' => '041',]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference' => self::REFERENCE_TAKEN,]);

        $this->assertDatabaseCount('songs', 1);
        $this->assertDatabaseMissing('songs', ['title' => 'Autre cantique',]);
    }

    // Les espaces autour de la saisie sont retirés avant la comparaison
    public function test_the_reference_is_compared_without_the_surrounding_spaces(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->song('Il est né le divin Enfant', '041');

        $this->postJson('/api/songs', $this->payload(['reference' => ' 041 ',]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference',]);
    }

    // Comparaison exacte : « 41 » n'est pas « 041 »
    public function test_a_different_reference_is_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->song('Il est né le divin Enfant', '041');

        $this->postJson('/api/songs', $this->payload(['reference' => '41',]))->assertCreated();

        $this->assertDatabaseCount('songs', 2);
    }

    // Le titre n'est pas la clé : deux cantiques de même titre, de références différentes, cohabitent
    public function test_the_same_title_with_another_reference_is_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->song('Gloria', '012');

        $this->postJson('/api/songs', $this->payload(['title' => 'Gloria', 'reference' => '013',]))->assertCreated();

        $this->assertDatabaseCount('songs', 2);
    }

    // Une référence absente ne réserve rien : plusieurs cantiques sans référence (absente, null ou vide)
    public function test_several_songs_can_have_no_reference(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/songs', $this->payload(['title' => 'Un',]))->assertCreated();
        $this->postJson('/api/songs', $this->payload(['title' => 'Deux', 'reference' => null,]))->assertCreated();
        $this->postJson('/api/songs', $this->payload(['title' => 'Trois', 'reference' => '',]))->assertCreated();

        $this->assertDatabaseCount('songs', 3);
    }

    public function test_a_song_keeps_its_own_reference_when_it_is_updated(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $song = $this->song('Il est né le divin Enfant', '041');

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Il est né (modifié)', 'reference' => '041',])
            ->assertOk()
            ->assertJsonPath('data.title', 'Il est né (modifié)')
            ->assertJsonPath('data.reference', '041');
    }

    public function test_a_song_cannot_take_the_reference_of_another_one(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->song('Il est né le divin Enfant', '041');
        $other = $this->song('Minuit, chrétiens', '058');

        $this->putJson("/api/songs/{$other->id}", ['title' => 'Minuit, chrétiens', 'reference' => '041',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference' => self::REFERENCE_TAKEN,]);

        $this->assertSame('058', $other->fresh()->reference);
    }

    // Une référence libérée peut être reprise : le cantique qui la portait en a changé
    public function test_a_reference_released_by_an_update_can_be_reused(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $song = $this->song('Il est né le divin Enfant', '041');

        $this->putJson("/api/songs/{$song->id}", ['title' => 'Il est né le divin Enfant', 'reference' => '042',])->assertOk();
        $this->postJson('/api/songs', $this->payload(['title' => 'Autre cantique', 'reference' => '041',]))->assertCreated();

        $this->assertDatabaseCount('songs', 2);
    }

    // Filet : l'index unique refuse la référence même quand le contrôle de la requête a été passé (écriture simultanée).
    // Les Actions sont appelées sans FormRequest, comme le ferait une requête qui a validé juste avant l'autre
    public function test_the_unique_index_turns_a_race_on_creation_into_a_validation_error(): void
    {
        $this->song('Il est né le divin Enfant', '041');
        $dto = new CreateSongDTO(title: 'Autre cantique', author: null, reference: '041', notes: null, sections: []);

        try {
            app(CreateSongAction::class)($dto);
            $this->fail('La référence en double aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(['reference' => [self::REFERENCE_TAKEN,],], $e->errors());
        }

        $this->assertDatabaseCount('songs', 1);
    }

    public function test_the_unique_index_turns_a_race_on_update_into_a_validation_error(): void
    {
        $this->song('Il est né le divin Enfant', '041');
        $other = $this->song('Minuit, chrétiens', '058');
        $dto = new UpdateSongDTO(id: $other->id, title: 'Modifié', author: null, reference: '041', notes: null, sections: null);

        try {
            app(UpdateSongAction::class)($dto);
            $this->fail('La référence en double aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(['reference' => [self::REFERENCE_TAKEN,],], $e->errors());
        }

        $this->assertSame('058', $other->fresh()->reference);
        $this->assertSame('Minuit, chrétiens', $other->fresh()->title);
    }

    // Seule la violation de l'index de la référence devient un 422 « référence déjà utilisée » (revue de la PR #24) : sous
    // PostgreSQL le nom de l'index figure dans le message, sous SQLite la colonne

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "songs" ("title") values (?)', [], new Exception($message));
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation de la référence ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index de la référence'  => ['ERROR: duplicate key value violates unique constraint "songs_reference_unique"', true,],
            'SQLite, colonne de la référence'    => ['UNIQUE constraint failed: songs.reference', true,],
            'PostgreSQL, uuid du cantique'       => ['ERROR: duplicate key value violates unique constraint "songs_uuid_unique"', false,],
            'SQLite, uuid du cantique'           => ['UNIQUE constraint failed: songs.uuid', false,],
            'PostgreSQL, uuid d\'une section'    => ['ERROR: duplicate key value violates unique constraint "song_sections_uuid_unique"', false,],
            'SQLite, uuid d\'une section'        => ['UNIQUE constraint failed: song_sections.uuid', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_reference_index_is_recognised_as_a_reference_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(SongRepository::class)->isReferenceViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_reference_on_creation(): void
    {
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "songs_uuid_unique"');
        $this->partialMock(SongRepository::class, fn (MockInterface $mock) => $mock->shouldReceive('create')->andThrow($violation));

        $this->expectExceptionObject($violation);

        app(CreateSongAction::class)(new CreateSongDTO(title: 'Gloria', author: null, reference: '041', notes: null, sections: []));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_reference_on_update(): void
    {
        $song = $this->song('Gloria', '041');
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "songs_uuid_unique"');
        $this->partialMock(SongRepository::class, fn (MockInterface $mock) => $mock->shouldReceive('update')->andThrow($violation));

        $this->expectExceptionObject($violation);

        app(UpdateSongAction::class)(new UpdateSongDTO(id: $song->id, title: 'Modifié', author: null, reference: '042', notes: null, sections: null));
    }

    // ── Dans le répertoire ──────────────────────────────────────────────────

    // Le cantique ajouté par l'admin est lu par la liste (US-04) et sa fiche (US-05), pour un membre
    public function test_the_new_song_is_in_the_repertoire(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $id = $this->postJson('/api/songs', $this->payload(['author' => 'Anonyme', 'reference' => '12',]))
            ->assertCreated()
            ->json('data.id');

        $this->actingAsRole(RoleName::Member);

        $this->getJson('/api/songs')
            ->assertOk()
            ->assertJsonPath('meta.songs_count', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.title', 'Gloria')
            ->assertJsonPath('data.0.author', 'Anonyme')
            ->assertJsonPath('data.0.reference', '12');

        $this->getJson("/api/songs/{$id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Gloria')
            ->assertJsonCount(1, 'data.sections');
    }

    public function test_the_song_found_by_its_uuid_is_the_one_created(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/songs', $this->payload())->assertCreated();

        $this->assertSame($response->json('data.id'), Song::where('uuid', $response->json('data.uuid'))->value('id'));
    }
}
