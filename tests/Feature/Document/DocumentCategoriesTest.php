<?php

namespace Tests\Feature\Document;

use App\Enums\RoleName;
use App\Models\DocumentCategory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Document\Concerns\CreatesDocuments;
use Tests\TestCase;

class DocumentCategoriesTest extends TestCase
{
    use CreatesDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_two_categories_exist_from_the_start(): void
    {
        $this->actingAsManager();
        $this->document(data: ['published_at' => null,]);

        $this->getJson('/api/document-categories')->assertOk()
            ->assertJsonPath('data.*.name', ['Vie courante', 'Événementiel',])
            ->assertJsonPath('data.*.code', [null, 'event',])
            ->assertJsonPath('data.*.documents_count', [1, 0,]);
    }

    // Le nombre de documents compte les brouillons : il n'est pas montré aux membres
    public function test_a_member_reads_the_categories_without_their_count(): void
    {
        $this->actingAsMember();

        $this->getJson('/api/document-categories')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.documents_count');
    }

    public function test_the_commission_adds_renames_and_deletes_a_category(): void
    {
        $this->actingAsManager();

        $id = $this->postJson('/api/document-categories', ['name' => 'Textes officiels',])
            ->assertCreated()
            ->assertJsonPath('data.documents_count', 0)
            ->json('data.id');
        $this->putJson("/api/document-categories/{$id}", ['name' => 'textes Officiels',])
            ->assertOk()
            ->assertJsonPath('data.name', 'textes Officiels');
        $this->deleteJson("/api/document-categories/{$id}")->assertNoContent();

        $this->assertNull(DocumentCategory::find($id));
    }

    #[DataProvider('invalidNames')]
    public function test_an_invalid_name_is_refused(mixed $name, string $message): void
    {
        $this->actingAsManager();

        $this->postJson('/api/document-categories', ['name' => $name,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => $message,]);
    }

    public static function invalidNames(): array
    {
        return [
            'vide'             => [' ', 'Le nom de la catégorie est obligatoire.',],
            'trop long'        => [str_repeat('a', 51), 'Le nom de la catégorie ne peut pas dépasser 50 caractères.',],
            'doublon sans accents' => ['EVENEMENTIEL', 'Cette catégorie existe déjà.',],
        ];
    }

    // « Événementiel » se renomme en gardant son rôle, mais ne se supprime pas
    public function test_the_event_category_is_renamed_but_never_deleted(): void
    {
        $this->actingAsManager();
        $category = DocumentCategory::firstWhere('code', 'event');

        $this->putJson("/api/document-categories/{$category->id}", ['name' => 'Événements',])
            ->assertOk()
            ->assertJsonPath('data.code', 'event');
        $this->deleteJson("/api/document-categories/{$category->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category');
    }

    public function test_a_category_with_a_document_is_not_deleted(): void
    {
        $this->actingAsManager();
        $this->document(data: ['published_at' => null,]);

        $this->deleteJson('/api/document-categories/'.$this->category()->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category' => 'Cette catégorie contient des documents : classez-les ailleurs d\'abord.',]);
    }

    #[DataProvider('rolesWithoutTheRight')]
    public function test_other_accounts_cannot_change_the_categories(RoleName $role): void
    {
        $this->actingAsMember($role);

        $this->postJson('/api/document-categories', ['name' => 'Autre',])->assertForbidden();
        // 403 avant tout 404
        $this->putJson('/api/document-categories/999', ['name' => 'Autre',])->assertForbidden();
        $this->deleteJson('/api/document-categories/999')->assertForbidden();
    }

    public static function rolesWithoutTheRight(): array
    {
        return ['membre' => [RoleName::Member,], 'bureau' => [RoleName::Bureau,],];
    }

    public function test_an_unknown_category_gives_a_404(): void
    {
        Sanctum::actingAs($this->account(RoleName::Admin));

        $this->putJson('/api/document-categories/999', ['name' => '',])->assertNotFound();
        $this->deleteJson('/api/document-categories/999')->assertNotFound();
    }
}
