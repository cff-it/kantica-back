<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\Song;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// POST /api/masses/{mass}/duplicate (KAN-24, US-21) : une nouvelle messe (date, nom liturgique et cycle saisis), copie des
// parties, des cantiques et de l'ordre de chant de la source, indépendante d'elle
class DuplicateMassTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $source;

    private Song $venez;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->source = $this->createMass($this->userWithRole(RoleName::Member));
        // Source de la maquette : refrain entre les couplets, couplet 3 décoché, Kyrie d'une seule section
        $this->venez = $this->venezDivinMessie();
        [$chorus, $verse1, $verse2, $verse3] = $this->venez->sections->all();
        $this->assignSong($this->source, 'Chant d\'entrée', $this->venez);
        $this->orderSections($this->source, 'Chant d\'entrée', [
            [$chorus, true,], [$verse1, true,], [$chorus, true,], [$verse2, true,], [$verse3, false,],
        ]);
        $this->assignSong($this->source, 'Kyrie', $this->createSong('Kyrie XVII', [[SectionType::Verse,],]));
    }

    public function test_the_copy_keeps_the_songs_and_the_section_order(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->postJson($this->url(), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.date', '2026-12-06')
            ->assertJsonPath('data.liturgical_name', '2e dimanche de l\'Avent')
            ->assertJsonPath('data.prayer_cycle', 'B')
            ->assertJsonCount(21, 'data.parts');

        $copy = Mass::findOrFail($response->json('data.id'));
        $this->assertNotSame($this->source->id, $copy->id);
        $this->assertSame($this->composition($this->source), $this->composition($copy));
        $this->assertSame(self::STRUCTURE_LABELS, array_column($response->json('data.parts'), 'label'));
        // Nouveaux identifiants : aucune partie, aucun cantique de messe partagé avec la source
        $this->assertEmpty(array_intersect(
            $copy->parts()->pluck('id')->all(),
            $this->source->parts()->pluck('id')->all(),
        ));
        $this->getJson("/api/masses/{$copy->uuid}")
            ->assertOk()
            ->assertJsonPath('data.parts.0.summary', 'R · C1 · R · C2')
            ->assertJsonPath('data.parts.1.summary', 'Texte complet');
    }

    // La copie appartient à qui duplique : lui et l'admin peuvent la supprimer
    public function test_the_copy_belongs_to_the_member_who_duplicates(): void
    {
        Sanctum::actingAs($this->member);

        $copy = $this->postJson($this->url(), $this->payload())->assertCreated()->json('data');

        $this->assertSame($this->member->id, Mass::findOrFail($copy['id'])->created_by);
        $this->deleteJson("/api/masses/{$copy['uuid']}")->assertNoContent();
    }

    // Modifier la copie ne touche pas la source, ni l'inverse
    public function test_the_copy_is_independent_from_the_source(): void
    {
        Sanctum::actingAs($this->member);
        $copy = Mass::findOrFail($this->postJson($this->url(), $this->payload())->assertCreated()->json('data.id'));
        $sourceBefore = $this->composition($this->source);

        [$chorus, $verse1] = $this->venez->sections->all();
        $this->orderSections($copy, 'Chant d\'entrée', [
            [$verse1, true,], [$chorus, false,], [$this->venez->sections[2], true,], [$this->venez->sections[3], true,],
        ]);
        $this->deleteJson("/api/masses/{$copy->uuid}/parts/{$this->part($copy, 'Kyrie')->id}/song")->assertOk();

        $this->assertSame($sourceBefore, $this->composition($this->source));

        $copyBefore = $this->composition($copy);
        $this->deleteJson("/api/masses/{$this->source->uuid}/parts/{$this->part($this->source, 'Chant d\'entrée')->id}/song")->assertOk();

        $this->assertSame($copyBefore, $this->composition($copy));
    }

    // La source n'est jamais modifiée par la duplication
    public function test_the_source_is_not_modified(): void
    {
        $before = [$this->source->fresh()->toArray(), $this->composition($this->source)];
        Sanctum::actingAs($this->member);

        $this->postJson($this->url(), $this->payload())->assertCreated();

        $this->assertSame($before, [$this->source->fresh()->toArray(), $this->composition($this->source)]);
    }

    // Une messe vide se duplique en une messe vide ; les notes ne sont pas recopiées (aucun écran ne les saisit)
    public function test_an_empty_mass_gives_an_empty_copy(): void
    {
        $empty = $this->createMass($this->member, '2026-12-13');
        $empty->update(['notes' => 'Note de la source',]);
        Sanctum::actingAs($this->member);

        $id = $this->postJson("/api/masses/{$empty->uuid}/duplicate", $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.notes', null)
            ->json('data.id');

        $copy = Mass::findOrFail($id);
        $this->assertSame(21, $copy->parts()->count());
        $this->assertSame(0, $copy->parts()->has('massSongs')->count());
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_refused(array $fields, string $field, string $message): void
    {
        Sanctum::actingAs($this->member);
        $count = Mass::count();

        $this->postJson($this->url(), [...$this->payload(), ...$fields])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame($count, Mass::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidFields(): array
    {
        return [
            'date absente'              => [['date' => null,], 'date', 'La date est obligatoire.',],
            'date au format jj/mm/aaaa' => [['date' => '06/12/2026',], 'date', 'La date est invalide.',],
            'date après 2100'           => [['date' => '2101-01-01',], 'date', 'La date doit être comprise entre 2000 et 2100.',],
            'nom absent'                => [['liturgical_name' => null,], 'liturgical_name', 'Le nom liturgique est obligatoire.',],
            'nom de 256 caractères'     => [['liturgical_name' => str_repeat('a', 256),], 'liturgical_name', 'Le nom liturgique ne doit pas dépasser 255 caractères.',],
            'cycle absent'              => [['prayer_cycle' => null,], 'prayer_cycle', 'Le cycle est obligatoire.',],
            'cycle inconnu'             => [['prayer_cycle' => 'D',], 'prayer_cycle', 'Le cycle doit être A, B ou C.',],
        ];
    }

    // La source est lue avant la validation : une messe inconnue donne un 404, même avec des champs invalides
    public function test_an_unknown_source_is_not_found(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/duplicate', $this->payload())->assertNotFound();
        $this->postJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/duplicate', [])->assertNotFound();
        $this->postJson('/api/masses/abc/duplicate', $this->payload())->assertNotFound();
    }

    #[DataProvider('roles')]
    public function test_every_role_duplicates_a_mass(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->postJson($this->url(), $this->payload())->assertCreated();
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

    // Le rôle est contrôlé sur la route, avec la classe : 403 avant tout 404 ; compte en attente refusé ; invité non connecté
    public function test_only_validated_members_duplicate_a_mass(): void
    {
        $count = Mass::count();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($this->url(), $this->payload())->assertForbidden();
        $this->postJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/duplicate', $this->payload())->assertForbidden();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->postJson($this->url(), $this->payload())->assertForbidden();

        $this->assertSame($count, Mass::count());
    }

    public function test_a_guest_cannot_duplicate_a_mass(): void
    {
        $this->postJson($this->url(), $this->payload())->assertUnauthorized();
    }

    // Sous PostgreSQL, la source, ses parties et leurs cantiques sont verrouillés pendant la copie : une composition de la
    // source, ou la suppression d'un de ses cantiques, passe avant ou après, jamais pendant
    public function test_the_source_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->member);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->postJson($this->url(), $this->payload())->assertCreated();

        $locks = array_filter($queries, fn (string $sql) => str_contains($sql, 'for update'));
        $this->assertNotEmpty(array_filter($locks, fn (string $sql) => str_contains($sql, '"masses"')));
        $this->assertNotEmpty(array_filter($locks, fn (string $sql) => str_contains($sql, '"mass_parts"')));
        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "songs"') && str_contains($sql, 'for share'),
        ));
    }

    // Un cantique supprimé de la source avant la copie : sa partie est copiée vide, sans erreur
    public function test_a_song_deleted_before_the_copy_leaves_its_part_empty(): void
    {
        $this->venez->delete();
        Sanctum::actingAs($this->member);

        $id = $this->postJson($this->url(), $this->payload())->assertCreated()->json('data.id');

        $copy = Mass::findOrFail($id);
        $this->assertNull($this->part($copy, 'Chant d\'entrée')->massSong);
        $this->assertNotNull($this->part($copy, 'Kyrie')->massSong);
    }

    private function url(): string
    {
        return "/api/masses/{$this->source->uuid}/duplicate";
    }

    /**
     * @return array<string, string>
     */
    private function payload(): array
    {
        return [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ];
    }

    /**
     * Composition d'une messe, sans identifiants propres à la messe : place, libellé, type, élément de la structure et texte
     * de chaque élément (KAN-107), chant, puis l'ordre de chant (strophe, cochée) dans l'ordre.
     *
     * @return list<array{0: int, 1: string, 2: string, 3: int|null, 4: string|null, 5: int|null, 6: list<array{0: int, 1: bool}>}>
     */
    private function composition(Mass $mass): array
    {
        return $mass->parts()->with(['massSong.sections',])->get()
            ->map(fn (MassPart $part) => [
                $part->position,
                $part->label,
                $part->kind->value,
                $part->mass_part_type_id,
                $part->text,
                $part->massSong?->song_id,
                $part->massSong?->sections->map(fn ($item) => [$item->song_section_id, $item->selected,])->all() ?? [],
            ])
            ->all();
    }
}
