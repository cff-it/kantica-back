<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSongSection;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// PUT /api/masses/{mass}/parts/{part}/sections (KAN-17) : l'ordre de chant du cantique d'une partie, liste complète. Une
// section peut revenir plusieurs fois (refrain répété), chacune est cochée ou non ; le cantique du répertoire ne change pas
class SetMassPartSectionOrderTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    private MassPart $entry;

    private Song $song;

    /** @var list<int> refrain, couplets 1, 2 et 3 */
    private array $sections;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
        $this->entry = $this->part($this->mass, 'Chant d\'entrée');
        $this->song = $this->venezDivinMessie();
        $this->sections = $this->song->sections->pluck('id')->all();
        Sanctum::actingAs($this->member);
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$this->entry->id}/song", ['song_id' => $this->song->id,])
            ->assertOk();
    }

    // Maquette : refrain avant chaque couplet chanté, troisième couplet décoché
    public function test_the_order_is_replaced_with_a_repeated_chorus_and_an_unselected_verse(): void
    {
        [$chorus, $verse1, $verse2, $verse3] = $this->sections;

        $this->putJson($this->url(), ['items' => [
            ['section_id' => $chorus, 'selected' => true,],
            ['section_id' => $verse1, 'selected' => true,],
            ['section_id' => $chorus, 'selected' => true,],
            ['section_id' => $verse2, 'selected' => true,],
            ['section_id' => $verse3, 'selected' => false,],
        ],])
            ->assertOk()
            ->assertJsonPath('data.parts.0.summary', 'R · C1 · R · C2')
            ->assertJsonPath('data.parts.0.order.2', ['section_id' => $chorus, 'selected' => true,])
            ->assertJsonPath('data.parts.0.order.4', ['section_id' => $verse3, 'selected' => false,]);

        $order = MassSongSection::orderBy('position')->get();
        $this->assertSame([$chorus, $verse1, $chorus, $verse2, $verse3,], $order->pluck('song_section_id')->all());
        $this->assertSame([0, 1, 2, 3, 4,], $order->pluck('position')->all());
        $this->assertSame([true, true, true, true, false,], $order->pluck('selected')->all());
        // Le cantique du répertoire ne change pas
        $this->assertSame($this->sections, $this->song->fresh()->sections->pluck('id')->all());
    }

    public function test_a_section_of_another_song_is_refused(): void
    {
        $other = $this->createSong('Rorate caeli', [[SectionType::Chorus,],]);

        $this->putJson($this->url(), ['items' => [
            ...$this->repertoireOrder(),
            ['section_id' => $other->sections->first()->id, 'selected' => true,],
        ],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Une strophe de l\'ordre n\'appartient pas au chant de cette partie.',]);

        $this->assertSame(4, MassSongSection::count());
    }

    // Chaque section du cantique reste dans l'éditeur, cochée ou non : une liste qui en oublie une est refusée
    public function test_a_missing_section_is_refused(): void
    {
        $this->putJson($this->url(), ['items' => array_slice($this->repertoireOrder(), 0, 3),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Chaque strophe du chant doit figurer dans l\'ordre, cochée ou non.',]);

        $this->putJson($this->url(), ['items' => [],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Chaque strophe du chant doit figurer dans l\'ordre, cochée ou non.',]);
    }

    // Une section ajoutée au cantique après la composition n'est pas dans l'ordre enregistré : la liste qui l'oublie est
    // refusée, celle qui la contient (décochée, comme le front l'ajoute) est acceptée
    public function test_a_section_added_to_the_song_after_the_composition_must_be_sent(): void
    {
        $added = $this->song->sections()->create([
            'type'     => SectionType::Verse,
            'lyrics'   => 'Quatrième couplet',
            'position' => 4,
        ]);

        $this->putJson($this->url(), ['items' => $this->repertoireOrder(),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Chaque strophe du chant doit figurer dans l\'ordre, cochée ou non.',]);

        $this->putJson($this->url(), ['items' => [
            ...$this->repertoireOrder(),
            ['section_id' => $added->id, 'selected' => false,],
        ],])
            ->assertOk()
            ->assertJsonPath('data.parts.0.summary', 'R · C1 · C2 · C3');
    }

    // Sous PostgreSQL, le cantique est verrouillé avec la partie : une modification simultanée du cantique passe avant ou
    // après l'écriture de l'ordre (revue de la PR)
    public function test_the_song_and_the_part_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson($this->url(), ['items' => $this->repertoireOrder(),])->assertOk();

        $locks = array_filter($queries, fn (string $sql) => str_contains($sql, 'for update'));
        $this->assertNotEmpty(array_filter($locks, fn (string $sql) => str_contains($sql, '"mass_parts"')));
        $this->assertNotEmpty(array_filter($locks, fn (string $sql) => str_contains($sql, '"songs"')));
    }

    public function test_a_part_without_song_has_no_order(): void
    {
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$this->part($this->mass, 'Kyrie')->id}/sections", ['items' => [],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items' => 'Aucun chant n\'est associé à cette partie.',]);
    }

    // Un cantique sans section a un ordre vide
    public function test_a_song_without_sections_accepts_an_empty_order(): void
    {
        $kyrie = $this->part($this->mass, 'Kyrie');
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$kyrie->id}/song", ['song_id' => $this->createSong('Kyrie XVII')->id,])
            ->assertOk();

        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$kyrie->id}/sections", ['items' => [],])
            ->assertOk()
            ->assertJsonPath('data.parts.1.order', []);
    }

    #[DataProvider('invalidBodies')]
    public function test_an_invalid_body_is_refused(array $body, string $field, string $message): void
    {
        $this->putJson($this->url(), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame(4, MassSongSection::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'liste absente'        => [[], 'items', 'L\'ordre des strophes est obligatoire.',],
            'pas une liste'        => [['items' => 'refrain',], 'items', 'L\'ordre des strophes est invalide.',],
            'section absente'      => [['items' => [['selected' => true,],],], 'items.0.section_id', 'Chaque élément doit indiquer sa strophe.',],
            'case absente'         => [['items' => [['section_id' => 1,],],], 'items.0.selected', 'Chaque élément doit indiquer s\'il est chanté.',],
            'case invalide'        => [['items' => [['section_id' => 1, 'selected' => 'oui',],],], 'items.0.selected', 'L\'indication « chantée » est invalide.',],
            'section trop grande'  => [['items' => [['section_id' => PHP_INT_MAX, 'selected' => true,],],], 'items.0.section_id', 'La strophe est invalide.',],
            'liste trop longue'    => [['items' => array_fill(0, 201, ['section_id' => 1, 'selected' => true,]),], 'items', 'L\'ordre ne peut pas dépasser 200 strophes.',],
        ];
    }

    public function test_a_part_of_another_mass_is_not_found(): void
    {
        $other = $this->createMass($this->member, '2026-12-06');

        $this->putJson("/api/masses/{$other->uuid}/parts/{$this->entry->id}/sections", ['items' => $this->repertoireOrder(),])
            ->assertNotFound();
    }

    #[DataProvider('roles')]
    public function test_every_role_sets_the_order(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->putJson($this->url(), ['items' => $this->repertoireOrder(),])->assertOk();
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function roles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    public function test_an_account_without_role_cannot_set_the_order(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson($this->url(), ['items' => $this->repertoireOrder(),])->assertForbidden();
    }

    public function test_a_guest_cannot_set_the_order(): void
    {
        $this->app['auth']->forgetGuards();

        $this->putJson($this->url(), ['items' => $this->repertoireOrder(),])->assertUnauthorized();
    }

    /**
     * @return list<array{section_id: int, selected: bool}>
     */
    private function repertoireOrder(): array
    {
        return array_map(fn (int $id) => ['section_id' => $id, 'selected' => true,], $this->sections);
    }

    private function url(): string
    {
        return "/api/masses/{$this->mass->uuid}/parts/{$this->entry->id}/sections";
    }
}
