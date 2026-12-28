<?php

namespace Tests\Feature\Document;

use App\Models\Document;
use App\Models\DocumentCategory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Document\Concerns\CreatesDocuments;
use Tests\TestCase;

// PDF importés (dépôt, ouverture signée, remplacement, retrait) et export en PDF des documents rédigés
class DocumentFilesTest extends TestCase
{
    use CreatesDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_a_pdf_is_imported_and_opened_by_its_signed_address(): void
    {
        $this->actingAsManager();
        $data = $this->import()->assertCreated()
            ->assertJsonPath('data.kind', 'imported')
            ->assertJsonPath('data.file.name', 'Statuts 2026.pdf')
            ->assertJsonPath('data.published_at', null)
            ->json('data');
        $this->putJson("/api/documents/{$data['uuid']}/publication", ['published' => true, 'version' => 1,])->assertOk();

        $this->actingAsMember();
        $url = $this->getJson('/api/documents')->assertOk()->json('data.0.file.url');
        $this->app['auth']->forgetGuards();

        $response = $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Altérée ou expirée : un texte en français
        $this->get($url.'0')->assertForbidden()->assertSee('Ce lien a expiré', false);
        $this->travel(121)->minutes();
        $this->get($url)->assertForbidden();
    }

    // L'adresse d'un brouillon porte la marque « brouillon » et vaut 10 minutes ; celle d'un document publié cesse de l'ouvrir
    // une fois repassé en brouillon
    public function test_a_draft_opens_only_with_an_address_issued_for_it(): void
    {
        $this->actingAsManager();
        $draft = $this->import()->json('data');
        $this->get($draft['file']['url'])->assertOk();

        $published = $this->putJson("/api/documents/{$draft['uuid']}/publication", ['published' => true, 'version' => 1,])
            ->json('data.file.url');
        $this->assertStringNotContainsString('draft', $published);
        $this->get($published)->assertOk();
        $this->putJson("/api/documents/{$draft['uuid']}/publication", ['published' => false, 'version' => 2,])->assertOk();
        $this->get($published)->assertNotFound()->assertSee('Ce document n\'est plus disponible.', false);

        $this->travel(11)->minutes();
        $this->get($draft['file']['url'])->assertForbidden();
    }

    public function test_only_a_real_pdf_of_ten_megabytes_is_accepted(): void
    {
        $this->actingAsManager();

        $this->import(self::pdf('faux.pdf', 'Un simple texte'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Le document doit être un PDF.',]);
        $this->import(self::pdf('lourd.pdf', '%PDF-1.4'.str_repeat("\n", 10 * 1024 * 1024)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Le PDF ne peut pas dépasser 10 Mo.',]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // La ligne n'est pas écrite (événement refusé hors de sa catégorie) : le fichier rangé avant elle est retiré
    public function test_the_file_is_removed_when_the_document_is_not_saved(): void
    {
        $this->actingAsManager();
        DB::listen(function ($query): void {
            // La catégorie disparaît entre la validation et l'enregistrement
            if (str_starts_with($query->sql, 'select count(*)') && str_contains($query->sql, 'document_categories')) {
                DocumentCategory::query()->whereNull('code')->delete();
            }
        });

        $this->import()->assertUnprocessable()->assertJsonValidationErrors('document_category_id');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_pdf_is_replaced_and_the_old_file_removed(): void
    {
        $this->actingAsManager();
        $uuid = $this->import()->json('data.uuid');
        $old = Document::sole()->file_path;

        $replace = fn (array $body) => $this->post("/api/documents/{$uuid}/file", $body, ['Accept' => 'application/json',]);
        $replace(['file' => self::pdf('v2.pdf'), 'version' => 1,])
            ->assertOk()
            ->assertJsonPath('data.file.name', 'v2.pdf')
            ->assertJsonPath('data.version', 2);

        // Une page périmée ne remplace rien, et son fichier n'est pas gardé
        $replace(['file' => self::pdf('v3.pdf'), 'version' => 1,])->assertConflict();
        $replace(['file' => self::pdf('v3.pdf'),])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame('v2.pdf', Document::sole()->file_name);

        Storage::disk('local')->assertMissing($old);
        $this->assertSame([Document::sole()->file_path,], Storage::disk('local')->allFiles());
    }

    // Un document rédigé n'a pas de fichier, un PDF importé n'a pas de contenu : chacun refuse les gestes de l'autre
    public function test_each_kind_refuses_the_other_ones_changes(): void
    {
        $this->actingAsManager();
        $written = $this->document();
        $imported = $this->import()->json('data.uuid');

        $this->post("/api/documents/{$written->uuid}/file", ['file' => self::pdf(), 'version' => 1,], ['Accept' => 'application/json',])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->putJson("/api/documents/{$imported}/content", ['content' => self::text('a'), 'version' => 1,])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->getJson("/api/documents/{$imported}/pdf")->assertUnprocessable()->assertJsonValidationErrors('document');
    }

    public function test_deleting_the_document_removes_its_file(): void
    {
        $this->actingAsManager();
        $uuid = $this->import()->json('data.uuid');

        // Annulée, la suppression laisse le fichier
        DB::beginTransaction();
        $this->deleteJson("/api/documents/{$uuid}")->assertNoContent();
        DB::rollBack();
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->deleteJson("/api/documents/{$uuid}")->assertNoContent();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_written_document_is_exported_as_a_pdf(): void
    {
        $cell = fn (string $type, string $text, array $attrs = []) => [
            'type' => $type, 'attrs' => $attrs, 'content' => self::text($text)['content'],
        ];
        $document = $this->document('Règlement intérieur', ['content' => self::doc([
            ['type' => 'heading', 'attrs' => ['level' => 1,], 'content' => self::text('Présences')['content'][0]['content'],],
            ...self::text('Accents : é è ç œ, 10 000 Ar')['content'],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [$cell('tableHeader', 'Jour'), $cell('tableHeader', 'Heure'),],],
                ['type' => 'tableRow', 'content' => [$cell('tableCell', 'Samedi', ['colspan' => 2, 'colwidth' => [120, 80,],]),],],
            ],],
            ['type' => 'pageBreak',],
            ...self::text('Seconde page')['content'],
        ]),]);
        $this->actingAsMember();

        $response = $this->get("/api/documents/{$document->uuid}/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('reglement-interieur.pdf');

        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertSame(2, preg_match_all('/\/Type \/Page\b/', (string) $response->getContent()));
    }

    private function import(mixed $file = null): TestResponse
    {
        return $this->post('/api/documents', [
            'title'                => 'Statuts',
            'document_category_id' => $this->category()->id,
            'file'                 => $file ?? self::pdf('Statuts 2026.pdf'),
        ], ['Accept' => 'application/json',]);
    }
}
