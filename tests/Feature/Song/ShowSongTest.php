<?php

namespace Tests\Feature\Song;

use App\DTOs\Song\SongDetailDTO;
use App\DTOs\Song\SongUsageDTO;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Resources\SongDetailResource;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET /api/songs/{song} : même droit que la liste du répertoire (SongPolicy::viewAny). Relevé par la revue de KAN-18 :
// un compte sans rôle, refusé sur la liste, pouvait lire chaque cantique par son identifiant.
// Fiche du cantique (KAN-25) : sections dans l'ordre, numéro de la pastille des couplets (`display_number`) et
// indicateur `can.update` du crayon de modification
class ShowSongTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_a_song(RoleName $role): void
    {
        $song = Song::create(['title' => 'Adeste fideles', 'author' => 'John Francis Wade',]);
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Adeste fideles');
    }

    public static function roles(): array
    {
        return [
            'admin'      => [RoleName::Admin,],
            'secrétaire' => [RoleName::Secretary,],
            'membre'     => [RoleName::Member,],
        ];
    }

    // Le 403 passe avant le 404 : un compte sans rôle n'apprend rien sur les identifiants existants
    public function test_an_account_without_role_cannot_read_a_song(): void
    {
        $song = Song::create(['title' => 'Adeste fideles',]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/songs/{$song->id}")->assertForbidden();
        $this->getJson('/api/songs/999')->assertForbidden();
    }

    public function test_an_unknown_song_is_not_found(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleName::Member->value);
        Sanctum::actingAs($user);

        $this->getJson('/api/songs/999')->assertNotFound();
        $this->getJson('/api/songs/abc')->assertNotFound();
    }

    public function test_a_guest_cannot_read_a_song(): void
    {
        $song = Song::create(['title' => 'Adeste fideles',]);

        $this->getJson("/api/songs/{$song->id}")->assertUnauthorized();
    }

    public function test_a_pending_member_cannot_read_a_song(): void
    {
        $song = Song::create(['title' => 'Adeste fideles',]);
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->getJson("/api/songs/{$song->id}")
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    // Cantique de la maquette « Fiche cantique » : un refrain saisi une fois, puis deux couplets sans numéro. Les sections
    // sont créées dans le désordre : seule la position compte, et les retours à la ligne du texte sont gardés
    public function test_the_sections_come_in_their_order_with_the_number_of_their_badge(): void
    {
        $song = Song::create(['title' => 'Il est né le divin Enfant', 'author' => 'Traditionnel', 'reference' => '041',]);
        $this->section($song, 2, SectionType::Verse, "Ah ! qu'il est beau, qu'il est charmant !");
        $this->section($song, 0, SectionType::Chorus, "Il est né le divin Enfant,\nJouez hautbois, résonnez musettes ;");
        $this->section($song, 1, SectionType::Verse, 'Depuis plus de quatre mille ans');
        $this->actingAsRole(RoleName::Member);

        $response = $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Il est né le divin Enfant')
            ->assertJsonPath('data.author', 'Traditionnel')
            ->assertJsonPath('data.reference', '041');

        $this->assertSame(
            [
                ['refrain', null, null, "Il est né le divin Enfant,\nJouez hautbois, résonnez musettes ;", 0,],
                ['couplet', null, 1, 'Depuis plus de quatre mille ans', 1,],
                ['couplet', null, 2, "Ah ! qu'il est beau, qu'il est charmant !", 2,],
            ],
            $this->sectionsOf($response->json('data.sections')),
        );
    }

    // Le numéro saisi par l'admin (KAN-38) l'emporte, le couplet suivant sans numéro le suit ; depuis KAN-97, un refrain
    // numéroté à la main affiche son numéro, et une strophe « autre » sans numéro n'en a pas
    public function test_an_entered_number_is_shown_and_the_next_verses_follow_it(): void
    {
        $song = Song::create(['title' => 'Gloria',]);
        $this->section($song, 0, SectionType::Verse, 'Trois', 3);
        $this->section($song, 1, SectionType::Verse, 'Quatre');
        $this->section($song, 2, SectionType::Chorus, 'Refrain', 2);
        $this->section($song, 3, SectionType::Other, 'Pont', null, 'Pont');
        $this->section($song, 4, SectionType::Verse, 'Cinq');
        $this->actingAsRole(RoleName::Member);

        $response = $this->getJson("/api/songs/{$song->id}")->assertOk();

        $this->assertSame(
            [
                ['couplet', 3, 3, 'Trois', 0,],
                ['couplet', null, 4, 'Quatre', 1,],
                ['refrain', 2, 2, 'Refrain', 2,],
                ['autre', null, null, 'Pont', 3,],
                ['couplet', null, 5, 'Cinq', 4,],
            ],
            $this->sectionsOf($response->json('data.sections')),
        );
    }

    // Auteur, référence, paroles et thèmes liturgiques (KAN-23) sont facultatifs (cantiques du jeu de démonstration,
    // enregistrés sans section)
    public function test_a_song_without_author_reference_or_sections_is_shown(): void
    {
        $song = Song::create(['title' => 'Kyrie XVII',]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.author', null)
            ->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.sections', [])
            ->assertJsonPath('data.categories', []);
    }

    // Le crayon de la fiche n'est affiché qu'à qui peut modifier le cantique : l'admin seulement (SongPolicy::update)
    #[DataProvider('updateRights')]
    public function test_the_song_says_whether_the_reader_can_update_it(RoleName $role, bool $canUpdate): void
    {
        $song = Song::create(['title' => 'Adeste fideles',]);
        $this->actingAsRole($role);

        $this->getJson("/api/songs/{$song->id}")
            ->assertOk()
            ->assertJsonPath('data.can.update', $canUpdate);
    }

    // Ressource sérialisée sans compte connecté (hors d'une route protégée) : aucun droit, et pas d'erreur 500
    public function test_without_an_account_the_resource_gives_no_update_right(): void
    {
        $song = Song::create(['title' => 'Adeste fideles',]);
        $usage = new SongUsageDTO(timesSung: 0, lastSung: null, history: []);
        $detail = new SongDetailDTO($song->load('sections'), $usage);

        $this->assertFalse(SongDetailResource::make($detail)->resolve(Request::create('/'))['can']['update']);
    }

    /**
     * @return array<string, array{RoleName, bool}>
     */
    public static function updateRights(): array
    {
        return [
            'admin'      => [RoleName::Admin, true,],
            'secrétaire' => [RoleName::Secretary, false,],
            'membre'     => [RoleName::Member, false,],
        ];
    }

    // Les sections arrivent en une seule requête (eager loading) : 30 sections ne coûtent pas plus de requêtes qu'une
    public function test_the_sections_are_loaded_in_a_single_query(): void
    {
        $short = Song::create(['title' => 'Court',]);
        $this->section($short, 0, SectionType::Verse, 'Un');
        $long = Song::create(['title' => 'Long',]);
        foreach (range(0, 29) as $position) {
            $this->section($long, $position, SectionType::Verse, "Couplet {$position}");
        }
        $this->actingAsRole(RoleName::Member);
        // Premier appel à part : les rôles du compte, lus une fois, restent ensuite chargés
        $this->getJson("/api/songs/{$short->id}")->assertOk();

        $shortQueries = $this->showQueries($short);
        $longQueries = $this->showQueries($long);

        $this->assertCount(count($shortQueries), $longQueries);
        $this->assertCount(1, array_filter($longQueries, fn (string $query) => str_contains($query, '"song_sections"')));
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    private function section(Song $song, int $position, SectionType $type, string $text, ?int $number = null, ?string $label = null): void
    {
        $song->sections()->create(['type' => $type, 'lyrics' => $text, 'number' => $number, 'label' => $label, 'position' => $position,]);
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array{string, int|null, int|null, string, int}> [type, numéro saisi, numéro de la pastille, texte, position]
     */
    private function sectionsOf(array $sections): array
    {
        return array_map(
            fn (array $section) => [
                $section['type'],
                $section['number'],
                $section['display_number'],
                $section['text'],
                $section['position'],
            ],
            $sections,
        );
    }

    /**
     * @return list<string> les requêtes SQL d'une lecture du cantique
     */
    private function showQueries(Song $song): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/songs/{$song->id}")->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $queries;
    }
}
