<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\MassPart;
use App\Models\MassPartType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET et PUT /api/mass-structure (KAN-107) : la structure des messes de la chorale, lue par les trois rôles, réglée par l'admin
// et la secrétaire, la liste complète d'un coup ; une nouvelle messe en recopie les éléments
class MassStructureTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // La structure de départ de la CFF : 21 éléments, leurs types, catégories et ce qu'ils acceptent
    public function test_the_structure_starts_with_the_cff_elements(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $response = $this->getJson('/api/mass-structure')->assertOk();

        $this->assertSame(self::STRUCTURE_LABELS, array_column($response->json('data'), 'label'));
        $element = fn (string $label) => collect($response->json('data'))->firstWhere('label', $label);
        $this->assertSame(
            ['label' => 'Kyrie', 'kind' => 'chant', 'category' => 'Kyrie', 'sunday_only' => false, 'allows_song' => true, 'allows_text' => false,],
            $this->summary($element('Kyrie')),
        );
        $this->assertSame(
            ['label' => 'Gloria', 'kind' => 'chant', 'category' => 'Gloria', 'sunday_only' => true, 'allows_song' => true, 'allows_text' => false,],
            $this->summary($element('Gloria')),
        );
        $this->assertSame(
            ['label' => '1re lecture', 'kind' => 'lecture', 'category' => null, 'sunday_only' => false, 'allows_song' => false, 'allows_text' => true,],
            $this->summary($element('1re lecture')),
        );
        // Psaume : une lecture, avec un chant facultatif ; prière universelle : une prière, avec un refrain chanté
        $this->assertSame(
            ['label' => 'Psaume', 'kind' => 'lecture', 'category' => 'Psaume', 'sunday_only' => false, 'allows_song' => true, 'allows_text' => true,],
            $this->summary($element('Psaume')),
        );
        $this->assertSame(
            ['label' => 'Prière universelle', 'kind' => 'priere', 'category' => 'Prière universelle', 'sunday_only' => false, 'allows_song' => true, 'allows_text' => true,],
            $this->summary($element('Prière universelle')),
        );
        // Credo et Pater : des chants qu'on peut aussi réciter (texte) ; le Credo et la 2e lecture, le dimanche seulement
        $this->assertSame(
            ['label' => 'Credo', 'kind' => 'chant', 'category' => 'Credo', 'sunday_only' => true, 'allows_song' => true, 'allows_text' => true,],
            $this->summary($element('Credo')),
        );
        $this->assertTrue($element('Pater noster')['allows_text']);
        $this->assertTrue($element('2e lecture')['sunday_only']);
        $this->assertSame('Communion', $element('Communion (chant 2)')['category']['name']);
    }

    // Lectures du jour (KAN-109) : les cinq éléments qui les reçoivent de l'AELF ; l'acclamation porte le verset (texte)
    public function test_the_structure_says_which_elements_receive_the_readings(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $readings = collect($this->getJson('/api/mass-structure')->assertOk()->json('data'))
            ->filter(fn (array $element) => $element['reading'] !== null)
            ->mapWithKeys(fn (array $element) => [$element['label'] => $element['reading'],])
            ->all();

        $this->assertSame(
            ['1re lecture' => 'lecture_1', 'Psaume' => 'psaume', '2e lecture' => 'lecture_2', 'Acclamation' => 'acclamation', 'Évangile' => 'evangile',],
            $readings,
        );
        $this->assertTrue($this->element('Acclamation')->allows_text);
    }

    // La lecture se déplace d'un élément à l'autre ; un chant qui en reçoit une accepte un texte ; une lecture n'est reçue
    // qu'une fois ; une nouvelle messe recopie la lecture de chaque élément
    public function test_the_admin_chooses_which_element_receives_a_reading(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $elements = MassPartType::query()->orderBy('position')->get()->map(fn (MassPartType $element) => $this->input($element, [
            'reading' => match ($element->name) {
                '1re lecture' => null,
                'Kyrie'       => 'lecture_1',
                default       => $element->reading?->value,
            },
        ]))->all();

        $this->putJson('/api/mass-structure', ['elements' => $elements,])->assertOk();

        $this->assertNull($this->element('1re lecture')->reading);
        $this->assertSame('lecture_1', $this->element('Kyrie')->reading->value);
        $this->assertTrue($this->element('Kyrie')->allows_text);
        $mass = $this->createMass($this->userWithRole(RoleName::Member));
        $this->assertSame('lecture_1', $this->part($mass, 'Kyrie')->reading->value);
        $this->assertNull($this->part($mass, '1re lecture')->reading);

        $elements[0]['reading'] = 'lecture_1';
        $this->putJson('/api/mass-structure', ['elements' => $elements,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['elements.1.reading' => 'Cette lecture est déjà reçue par un autre élément.',]);
    }

    // Un écran d'avant KAN-109 n'envoie pas `reading` : chaque élément garde sa lecture
    public function test_a_structure_without_readings_keeps_them(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $elements = MassPartType::query()->orderBy('position')->get()
            ->map(fn (MassPartType $element) => collect($this->input($element))->except('reading')->all())
            ->all();

        $this->putJson('/api/mass-structure', ['elements' => $elements,])->assertOk();

        $this->assertSame('evangile', $this->element('Évangile')->reading->value);
        $this->assertSame('psaume', $this->element('Psaume')->reading->value);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_structure(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->getJson('/api/mass-structure')->assertOk()->assertJsonCount(21, 'data');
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

    public function test_reading_needs_a_validated_member_with_a_role(): void
    {
        $this->getJson('/api/mass-structure')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/mass-structure')->assertForbidden();
    }

    // L'admin et la secrétaire règlent la structure : ordre, libellé, type, ajout et retrait, d'un seul envoi
    #[DataProvider('managers')]
    public function test_the_admin_and_the_secretary_update_the_structure(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));
        $kyrie = $this->element('Kyrie');
        $entry = $this->element('Chant d\'entrée');
        $ordinary = DB::table('song_categories')->where('family', 'ordinary')->where('name', 'Kyrie')->value('id');

        $response = $this->putJson('/api/mass-structure', ['elements' => [
            $this->input($kyrie, ['label' => 'Kyrie (grégorien)',]),
            $this->input($entry),
            ['label' => 'Annonces', 'kind' => 'annonce', 'category_id' => null, 'sunday_only' => false, 'allows_song' => false, 'allows_text' => true,],
        ],])->assertOk();

        $this->assertSame(['Kyrie (grégorien)', 'Chant d\'entrée', 'Annonces',], array_column($response->json('data'), 'label'));
        $this->assertSame($kyrie->id, $response->json('data.0.id'));
        $this->assertSame($ordinary, $response->json('data.0.category.id'));
        $this->assertSame([1, 2, 3,], MassPartType::orderBy('position')->pluck('position')->all());
        $this->assertDatabaseCount('mass_part_types', 3);
        $this->assertSame('annonce', DB::table('mass_part_types')->where('name', 'Annonces')->value('kind'));
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function managers(): array
    {
        return [
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    public function test_a_member_cannot_update_the_structure(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->putJson('/api/mass-structure', ['elements' => [],])->assertForbidden();
    }

    // Ce qu'un élément accepte suit son type : un chant accepte toujours un chant, un autre élément toujours un texte ; la
    // catégorie de l'ordinaire n'est gardée que pour un élément qui accepte un chant
    public function test_what_an_element_accepts_follows_its_kind(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $category = DB::table('song_categories')->where('family', 'ordinary')->where('name', 'Psaume')->value('id');

        $response = $this->putJson('/api/mass-structure', ['elements' => [
            ['label' => 'Chant', 'kind' => 'chant', 'category_id' => $category, 'sunday_only' => false, 'allows_song' => false, 'allows_text' => false,],
            ['label' => 'Lecture', 'kind' => 'lecture', 'category_id' => $category, 'sunday_only' => true, 'allows_song' => false, 'allows_text' => false,],
            ['label' => 'Psaume', 'kind' => 'lecture', 'category_id' => $category, 'sunday_only' => false, 'allows_song' => true, 'allows_text' => false,],
        ],])->assertOk();

        $this->assertSame([true, false, true,], array_column($response->json('data'), 'allows_song'));
        $this->assertSame([false, true, true,], array_column($response->json('data'), 'allows_text'));
        $this->assertSame([$category, null, $category,], array_map(fn (?array $item) => $item['id'] ?? null, array_column($response->json('data'), 'category')));
        $this->assertSame([false, true, false,], array_column($response->json('data'), 'sunday_only'));
    }

    // Deux libellés échangés d'un seul envoi : l'index unique du nom ne bloque pas
    public function test_two_labels_can_be_swapped(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $kyrie = $this->element('Kyrie');
        $gloria = $this->element('Gloria');

        $this->putJson('/api/mass-structure', ['elements' => [
            $this->input($kyrie, ['label' => 'Gloria',]),
            $this->input($gloria, ['label' => 'Kyrie',]),
        ],])->assertOk();

        $this->assertSame('Gloria', $kyrie->fresh()->name);
        $this->assertSame('Kyrie', $gloria->fresh()->name);
    }

    // Les messes existantes gardent leurs éléments : retirer ou renommer un élément de la structure ne les touche pas
    public function test_existing_masses_keep_their_elements(): void
    {
        $mass = $this->createMass($this->userWithRole(RoleName::Member));
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $kyrie = $this->element('Kyrie');

        $this->putJson('/api/mass-structure', ['elements' => [$this->input($kyrie, ['label' => 'Kyrie eleison',]),],])->assertOk();

        $this->assertSame(21, $mass->parts()->count());
        $this->assertSame(self::STRUCTURE_LABELS, $mass->parts()->pluck('label')->all());
        $entry = $this->part($mass, 'Chant d\'entrée');
        $this->assertNull($entry->mass_part_type_id);
        $this->assertSame($kyrie->id, $this->part($mass, 'Kyrie')->mass_part_type_id);
    }

    // Une nouvelle messe recopie la structure du moment : ses éléments, dans l'ordre, avec ce qu'ils acceptent
    public function test_a_new_mass_copies_the_current_structure(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->putJson('/api/mass-structure', ['elements' => [
            ['label' => 'Accueil', 'kind' => 'annonce', 'category_id' => null, 'sunday_only' => false, 'allows_song' => false, 'allows_text' => true,],
            $this->input($this->element('Chant d\'entrée')),
            $this->input($this->element('Credo')),
        ],])->assertOk();

        $mass = $this->createMass($this->userWithRole(RoleName::Member));

        $this->assertSame(
            [
                [1, 'Accueil', 'annonce', false, true,],
                [2, 'Chant d\'entrée', 'chant', true, false,],
                [3, 'Credo', 'chant', true, true,],
            ],
            $mass->parts()->get()->map(fn (MassPart $part) => [
                $part->position, $part->label, $part->kind->value, $part->allows_song, $part->allows_text,
            ])->all(),
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidStructures(): array
    {
        $element = ['label' => 'Kyrie', 'kind' => 'chant', 'category_id' => null, 'sunday_only' => false, 'allows_song' => true, 'allows_text' => false,];

        return [
            'liste vide'        => [['elements' => [],], 'elements', 'La structure doit avoir au moins un élément.',],
            'sans liste'        => [[], 'elements', 'La structure doit avoir au moins un élément.',],
            'trop d\'éléments'  => [['elements' => array_map(fn (int $i) => [...$element, 'label' => "É{$i}",], range(1, 51)),], 'elements', 'La structure ne peut pas dépasser 50 éléments.',],
            'libellé vide'      => [['elements' => [[...$element, 'label' => '   ',],],], 'elements.0.label', 'Le libellé est obligatoire.',],
            'libellé trop long' => [['elements' => [[...$element, 'label' => str_repeat('a', 101),],],], 'elements.0.label', 'Le libellé ne peut pas dépasser 100 caractères.',],
            'libellé en double' => [['elements' => [$element, [...$element, 'label' => ' kyrie ',],],], 'elements.1.label', 'Ce libellé est déjà dans la structure.',],
            'accents en double' => [['elements' => [[...$element, 'label' => 'Évangile',], [...$element, 'label' => 'evangile',],],], 'elements.1.label', 'Ce libellé est déjà dans la structure.',],
            'type inconnu'      => [['elements' => [[...$element, 'kind' => 'psaume',],],], 'elements.0.kind', 'Le type doit être chant, lecture, prière, annonce, antienne ou autre.',],
            'élément inconnu'   => [['elements' => [[...$element, 'id' => 999999,],],], 'elements.0.id', 'Cet élément vient d\'être retiré de la structure : rechargez la page.',],
            'case invalide'     => [['elements' => [[...$element, 'sunday_only' => 'oui',],],], 'elements.0.sunday_only', '« Dimanche seulement » est invalide.',],
            'lecture inconnue'  => [['elements' => [[...$element, 'reading' => 'lecture_3',],],], 'elements.0.reading', 'La lecture doit être la 1re lecture, le psaume, la 2e lecture, l\'acclamation ou l\'Évangile.',],
        ];
    }

    #[DataProvider('invalidStructures')]
    public function test_an_invalid_structure_is_refused(array $payload, string $field, string $message): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson('/api/mass-structure', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertDatabaseCount('mass_part_types', 21);
    }

    // La catégorie d'un élément vient de l'ordinaire de la liturgie : un temps ou un thème est refusé
    public function test_the_category_comes_from_the_ordinary(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $season = DB::table('song_categories')->where('family', 'season')->value('id');

        $this->putJson('/api/mass-structure', ['elements' => [
            ['label' => 'Kyrie', 'kind' => 'chant', 'category_id' => $season, 'sunday_only' => false, 'allows_song' => true, 'allows_text' => false,],
        ],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['elements.0.category_id' => 'Cette catégorie n\'existe pas dans l\'ordinaire de la liturgie.',]);
    }

    // Un même élément ne peut pas revenir deux fois
    public function test_an_element_cannot_appear_twice(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $kyrie = $this->element('Kyrie');

        $this->putJson('/api/mass-structure', ['elements' => [
            $this->input($kyrie),
            $this->input($kyrie, ['label' => 'Kyrie 2',]),
        ],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['elements.1.id' => 'Cet élément est en double.',]);
    }

    // Sous PostgreSQL, la structure est verrouillée pendant l'enregistrement : deux enregistrements passent l'un après l'autre
    public function test_the_structure_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson('/api/mass-structure', ['elements' => [$this->input($this->element('Kyrie')),],])->assertOk();

        $this->assertNotEmpty(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, 'from "mass_part_types"') && str_contains($sql, 'for update'),
        ));
    }

    private function element(string $label): MassPartType
    {
        return MassPartType::where('name', $label)->firstOrFail();
    }

    /**
     * Élément tel que l'écran le renvoie, avec ses valeurs actuelles, modifiées par `$changes`.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(MassPartType $element, array $changes = []): array
    {
        return [
            'id'          => $element->id,
            'label'       => $element->name,
            'kind'        => $element->kind->value,
            'category_id' => $element->song_category_id,
            'sunday_only' => $element->sunday_only,
            'allows_song' => $element->allows_song,
            'allows_text' => $element->allows_text,
            'reading'     => $element->reading?->value,
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array<string, mixed>
     */
    private function summary(array $element): array
    {
        return [
            'label'       => $element['label'],
            'kind'        => $element['kind'],
            'category'    => $element['category']['name'] ?? null,
            'sunday_only' => $element['sunday_only'],
            'allows_song' => $element['allows_song'],
            'allows_text' => $element['allows_text'],
        ];
    }
}
