<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Éléments d'une messe (KAN-107, second temps) : POST /api/masses/{mass}/parts (ajout, en dernier), PUT …/parts/{part}
// (libellé, texte), DELETE …/parts/{part} (retrait) et PUT …/parts/order (ordre, liste complète), ouverts aux trois rôles
// comme la modification d'une messe ; chaque réponse est la messe composée
class MassPartsTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
    }

    // Un élément ajouté prend la dernière place ; ce qu'il accepte suit son type
    public function test_an_added_element_comes_last(): void
    {
        Sanctum::actingAs($this->member);

        $response = $this->postJson($this->url('/parts'), [
            'label'       => 'Annonces',
            'kind'        => 'annonce',
            'category_id' => null,
            'allows_song' => false,
            'allows_text' => false,
        ])->assertOk();

        $response->assertJsonCount(22, 'data.parts')
            ->assertJsonPath('data.parts.21.label', 'Annonces')
            ->assertJsonPath('data.parts.21.kind', 'annonce')
            ->assertJsonPath('data.parts.21.position', 22)
            ->assertJsonPath('data.parts.21.allows_song', false)
            ->assertJsonPath('data.parts.21.allows_text', true)
            ->assertJsonPath('data.parts.21.text', null);
    }

    // Un élément repris de la structure garde sa lecture du jour (KAN-109), et accepte alors un texte
    public function test_an_added_element_keeps_its_reading(): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson($this->url('/parts'), [
            'label'       => 'Évangile (forme brève)',
            'kind'        => 'chant',
            'category_id' => null,
            'allows_song' => true,
            'allows_text' => false,
            'reading'     => 'evangile',
        ])
            ->assertOk()
            ->assertJsonPath('data.parts.21.reading', 'evangile')
            ->assertJsonPath('data.parts.21.allows_text', true)
            ->assertJsonPath('data.parts.21.reference', null);
        $this->postJson($this->url('/parts'), ['label' => 'Autre', 'kind' => 'autre', 'allows_song' => false, 'allows_text' => true, 'reading' => 'lecture_9',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reading' => 'La lecture doit être la 1re lecture, le psaume, la 2e lecture, l\'acclamation ou l\'Évangile.',]);
    }

    // Un chant ajouté accepte un chant ; sa catégorie de l'ordinaire est gardée
    public function test_an_added_song_keeps_its_category(): void
    {
        Sanctum::actingAs($this->member);
        $category = DB::table('song_categories')->where('family', 'ordinary')->where('name', 'Communion')->value('id');

        $this->postJson($this->url('/parts'), [
            'label'       => 'Communion (chant 3)',
            'kind'        => 'chant',
            'category_id' => $category,
            'allows_song' => false,
            'allows_text' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.parts.21.allows_song', true)
            ->assertJsonPath('data.parts.21.category_id', $category);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidElements(): array
    {
        $element = ['label' => 'Annonces', 'kind' => 'annonce', 'category_id' => null, 'allows_song' => false, 'allows_text' => true,];

        return [
            'sans libellé'    => [[...$element, 'label' => '  ',], 'label', 'Le libellé est obligatoire.',],
            'libellé long'    => [[...$element, 'label' => str_repeat('a', 101),], 'label', 'Le libellé ne peut pas dépasser 100 caractères.',],
            'type inconnu'    => [[...$element, 'kind' => 'psaume',], 'kind', 'Le type doit être chant, lecture, prière, annonce, antienne ou autre.',],
            'catégorie temps' => [[...$element, 'kind' => 'chant', 'category_id' => 'temps',], 'category_id', 'Cette catégorie n\'existe pas dans l\'ordinaire de la liturgie.',],
        ];
    }

    #[DataProvider('invalidElements')]
    public function test_an_invalid_element_is_refused(array $payload, string $field, string $message): void
    {
        Sanctum::actingAs($this->member);

        $this->postJson($this->url('/parts'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(21, $this->mass->parts()->count());
    }

    // Le texte d'un élément qui en porte (lecture, prière, annonce…), et son libellé ; un texte vide le retire
    public function test_the_text_and_label_of_an_element_are_saved(): void
    {
        Sanctum::actingAs($this->member);
        $reading = $this->part($this->mass, '1re lecture');

        $this->putJson($this->url("/parts/{$reading->id}"), ['label' => 'Première lecture', 'text' => "Lecture du livre d'Isaïe\nEn ces jours-là…",])
            ->assertOk()
            ->assertJsonPath('data.parts.3.label', 'Première lecture')
            ->assertJsonPath('data.parts.3.text', "Lecture du livre d'Isaïe\nEn ces jours-là…");

        $this->putJson($this->url("/parts/{$reading->id}"), ['text' => '   ',])->assertOk()->assertJsonPath('data.parts.3.text', null);
        $this->assertSame('Première lecture', $reading->fresh()->label);
    }

    // Un chant récité (Credo) porte un texte ; un autre chant n'en porte pas
    public function test_only_elements_that_allow_a_text_carry_one(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson($this->url("/parts/{$this->part($this->mass, 'Credo')->id}"), ['text' => 'Je crois en Dieu…',])->assertOk();
        $this->putJson($this->url("/parts/{$this->part($this->mass, 'Kyrie')->id}"), ['text' => 'Seigneur, prends pitié.',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['text' => 'Cet élément ne porte pas de texte.',]);
    }

    public function test_an_update_needs_a_label_or_a_text(): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson($this->url("/parts/{$this->part($this->mass, 'Kyrie')->id}"), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label' => 'Envoyez un libellé, un texte ou « Projeter ».',]);
        $this->putJson($this->url("/parts/{$this->part($this->mass, 'Kyrie')->id}"), ['label' => '',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label' => 'Le libellé est obligatoire.',]);
    }

    // Un élément retiré part avec son chant et son ordre de chant ; les autres sont renumérotés dans leur ordre
    public function test_a_removed_element_leaves_with_its_song(): void
    {
        $this->assignSong($this->mass, 'Kyrie', $this->createSong('Kyrie XVII', [[SectionType::Verse,],]));
        $kyrie = $this->part($this->mass, 'Kyrie');
        Sanctum::actingAs($this->member);

        $response = $this->deleteJson($this->url("/parts/{$kyrie->id}"))->assertOk();

        $this->assertModelMissing($kyrie);
        $this->assertDatabaseCount('mass_songs', 0);
        $this->assertSame(range(1, 20), array_column($response->json('data.parts'), 'position'));
        $this->assertNotContains('Kyrie', array_column($response->json('data.parts'), 'label'));
        // La structure ne change pas
        $this->assertDatabaseHas('mass_part_types', ['name' => 'Kyrie',]);
    }

    // L'ordre des éléments : la liste complète, chacun une fois
    public function test_the_elements_are_reordered(): void
    {
        Sanctum::actingAs($this->member);
        $ids = $this->mass->parts()->pluck('id')->all();
        $reversed = array_reverse($ids);

        $response = $this->putJson($this->url('/parts/order'), ['part_ids' => $reversed,])->assertOk();

        $this->assertSame($reversed, array_column($response->json('data.parts'), 'id'));
        $this->assertSame(range(1, 21), array_column($response->json('data.parts'), 'position'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidOrders(): array
    {
        return [
            'incomplète'  => ['missing', 'Les éléments de la messe ont changé entre-temps : rechargez la page.',],
            'étrangère'   => ['foreign', 'Les éléments de la messe ont changé entre-temps : rechargez la page.',],
        ];
    }

    #[DataProvider('invalidOrders')]
    public function test_an_order_must_list_every_element_once(string $case, string $message): void
    {
        Sanctum::actingAs($this->member);
        $ids = $this->mass->parts()->pluck('id')->all();
        $other = $this->createMass($this->member, '2026-12-06');
        $ids = $case === 'missing' ? array_slice($ids, 1) : [...array_slice($ids, 1), $other->parts()->value('id'),];

        $this->putJson($this->url('/parts/order'), ['part_ids' => $ids,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['part_ids' => $message,]);
    }

    public function test_a_duplicate_element_in_the_order_is_refused(): void
    {
        Sanctum::actingAs($this->member);
        $ids = $this->mass->parts()->pluck('id')->all();

        $this->putJson($this->url('/parts/order'), ['part_ids' => [...$ids, $ids[0],],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['part_ids.21' => 'Cet élément est en double.',]);
    }

    // Un élément qui n'accepte pas de chant (une lecture) le refuse ; le psaume l'accepte
    public function test_a_song_only_goes_to_an_element_that_accepts_one(): void
    {
        Sanctum::actingAs($this->member);
        $song = $this->createSong('Psaume 24', [[SectionType::Chorus,],]);

        $this->putJson($this->url("/parts/{$this->part($this->mass, '1re lecture')->id}/song"), ['song_id' => $song->id,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['song_id' => 'Cet élément ne reçoit pas de chant.',]);
        $this->putJson($this->url("/parts/{$this->part($this->mass, 'Psaume')->id}/song"), ['song_id' => $song->id,])->assertOk();
    }

    // Un élément d'une autre messe : 404
    public function test_an_element_of_another_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->member);
        $other = $this->createMass($this->member, '2026-12-06');
        $foreign = $this->part($other, 'Kyrie');

        $this->putJson($this->url("/parts/{$foreign->id}"), ['label' => 'Kyrie',])->assertNotFound();
        $this->deleteJson($this->url("/parts/{$foreign->id}"))->assertNotFound();
        $this->assertModelExists($foreign);
    }

    #[DataProvider('roles')]
    public function test_every_role_edits_the_elements(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->postJson($this->url('/parts'), ['label' => 'Annonces', 'kind' => 'annonce', 'allows_song' => false, 'allows_text' => true,])
            ->assertOk();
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

    public function test_an_account_without_role_or_a_guest_cannot_edit_the_elements(): void
    {
        $this->postJson($this->url('/parts'), [])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson($this->url('/parts'), [])->assertForbidden();
        $this->deleteJson($this->url("/parts/{$this->part($this->mass, 'Kyrie')->id}"))->assertForbidden();
    }

    // Sous PostgreSQL, la messe est verrouillée pendant un ajout, un retrait ou un déplacement
    public function test_the_mass_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->member);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson($this->url('/parts/order'), ['part_ids' => $this->mass->parts()->pluck('id')->all(),])->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'),
        ));
    }

    private function url(string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}{$suffix}";
    }
}
