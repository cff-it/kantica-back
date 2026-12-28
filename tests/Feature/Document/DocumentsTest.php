<?php

namespace Tests\Feature\Document;

use App\Enums\DocumentKind;
use App\Enums\RoleName;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Document\Concerns\CreatesDocuments;
use Tests\TestCase;

// Menu « Documentation » : tout membre lit les documents publiés ; le droit « gérer la documentation » les écrit
class DocumentsTest extends TestCase
{
    use CreatesDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_a_member_reads_the_published_documents_only(): void
    {
        $draft = $this->document('Brouillon', ['published_at' => null,]);
        $this->document('Statuts');
        $charter = $this->document('écoute et respect');
        $this->actingAsMember();

        $this->getJson('/api/documents')->assertOk()
            ->assertJsonPath('data.*.title', ['écoute et respect', 'Statuts',])
            ->assertJsonPath('data.0.category.name', 'Vie courante')
            ->assertJsonMissingPath('data.0.content');
        $this->getJson("/api/documents/{$charter->uuid}")->assertOk()
            ->assertJsonPath('data.content.content.0.content.0.text', 'Article premier.')
            ->assertJsonPath('data.can.update', false);
        $this->getJson("/api/documents/{$draft->uuid}")->assertNotFound();
        $this->getJson("/api/documents/{$draft->uuid}/pdf")->assertNotFound();
    }

    public function test_the_commission_also_reads_the_drafts(): void
    {
        $draft = $this->document('Brouillon', ['published_at' => null,]);
        $this->actingAsManager();

        $this->getJson('/api/documents')->assertOk()->assertJsonPath('data.0.published_at', null);
        $this->getJson("/api/documents/{$draft->uuid}")->assertOk()->assertJsonPath('data.can.update', true);
    }

    public function test_the_list_takes_a_constant_number_of_queries(): void
    {
        $event = Event::factory()->create();
        $this->document('A', ['event_id' => $event->id,]);
        $this->actingAsMember();
        $this->getJson('/api/documents')->assertOk();

        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->getJson('/api/documents')->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $count();
        $this->document('B', ['event_id' => Event::factory()->create()->id,]);
        $this->document('C');

        $this->assertSame($before, $count());
    }

    public function test_a_written_document_starts_as_a_draft_then_is_published(): void
    {
        $user = $this->actingAsManager();

        $uuid = $this->postJson('/api/documents', [
            'title'                => 'Code de conduite',
            'description'          => 'À lire par tous',
            'document_category_id' => $this->category()->id,
        ])->assertCreated()
            ->assertJsonPath('data.kind', 'written')
            ->assertJsonPath('data.file', null)
            ->assertJsonPath('data.content', null)
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.published_at', null)
            ->json('data.uuid');
        $this->assertSame($user->id, Document::sole()->created_by);

        // Vide, il ne se publie pas
        $this->putJson("/api/documents/{$uuid}/publication", ['published' => true, 'version' => 1,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('published');

        // Les espaces entre deux styles sont gardés
        $content = self::doc([['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Respect ',],
            ['type' => 'text', 'marks' => [['type' => 'bold',],], 'text' => ' et écoute',],
        ],],]);
        $this->putJson("/api/documents/{$uuid}/content", ['content' => $content, 'version' => 1,])
            ->assertOk()
            ->assertJsonPath('data.content', $content)
            ->assertJsonPath('data.version', 2);

        $this->assertNotNull($this->putJson("/api/documents/{$uuid}/publication", ['published' => true, 'version' => 2,])
            ->assertOk()->json('data.published_at'));
        $this->putJson("/api/documents/{$uuid}/publication", ['published' => false, 'version' => 3,])
            ->assertOk()->assertJsonPath('data.published_at', null)->assertJsonPath('data.version', 4);
    }

    // Reprise du texte d'un PDF : le document est créé avec son contenu
    public function test_a_document_is_created_with_its_content(): void
    {
        $this->actingAsManager();

        $this->postJson('/api/documents', [
            'title'                => 'Statuts',
            'document_category_id' => $this->category()->id,
            'content'              => self::text('Article 1'),
        ])->assertCreated()->assertJsonPath('data.content', self::text('Article 1'));
    }

    public function test_the_information_is_changed(): void
    {
        $document = $this->document();
        $event = Event::factory()->create();
        $this->actingAsManager();
        $body = [
            'title'                => 'Sortie à Antsirabe',
            'document_category_id' => DocumentCategory::firstWhere('code', 'event')->id,
            'event_uuid'           => $event->uuid,
            'version'              => 1,
        ];

        $this->putJson("/api/documents/{$document->uuid}", $body)->assertOk()
            ->assertJsonPath('data.title', 'Sortie à Antsirabe')
            ->assertJsonPath('data.category.code', 'event')
            ->assertJsonPath('data.event.uuid', $event->uuid)
            ->assertJsonPath('data.version', 2);

        // Les documents de l'événement (sa fiche)
        $this->document('Autre');
        $this->getJson("/api/documents?event={$event->uuid}")->assertOk()->assertJsonPath('data.*.title', ['Sortie à Antsirabe',]);
        $this->getJson('/api/documents?event='.Str::uuid())->assertOk()->assertJsonCount(0, 'data');

        // Un événement supprimé laisse le document
        $event->delete();
        $this->getJson("/api/documents/{$document->uuid}")->assertOk()->assertJsonPath('data.event', null);
    }

    public function test_only_an_event_document_is_linked_to_an_event(): void
    {
        $this->actingAsManager();

        $this->postJson('/api/documents', [
            'title'                => 'Statuts',
            'document_category_id' => $this->category()->id,
            'event_uuid'           => Event::factory()->create()->uuid,
        ])->assertUnprocessable()->assertJsonValidationErrors('event_uuid');
        $this->assertSame(0, Document::count());
    }

    // L'événement disparaît entre la validation et l'enregistrement : rien n'est enregistré sans lui
    public function test_an_event_deleted_meanwhile_is_refused(): void
    {
        $this->actingAsManager();
        $event = Event::factory()->create();
        DB::listen(function ($query) use ($event): void {
            if (str_starts_with($query->sql, 'select count(*)') && str_contains($query->sql, 'events')) {
                Event::query()->whereKey($event->id)->delete();
            }
        });

        $this->postJson('/api/documents', [
            'title'                => 'Sortie',
            'document_category_id' => DocumentCategory::firstWhere('code', 'event')->id,
            'event_uuid'           => $event->uuid,
        ])->assertUnprocessable()->assertJsonValidationErrors(['event_uuid' => 'Cet événement n\'existe plus.',]);
        $this->assertSame(0, Document::count());
    }

    // Publier compte comme une modification : une page périmée ne publie pas, et un texte ouvert avant ne s'enregistre pas
    public function test_the_publication_checks_and_changes_the_version(): void
    {
        $document = $this->document();
        $this->actingAsManager();
        $url = "/api/documents/{$document->uuid}";

        $this->putJson("{$url}/publication", ['published' => false,])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->putJson("{$url}/publication", ['published' => false, 'version' => 1,])->assertOk()->assertJsonPath('data.version', 2);
        $this->putJson("{$url}/publication", ['published' => true, 'version' => 1,])->assertConflict();
        $this->putJson("{$url}/content", ['content' => self::text('Périmé'), 'version' => 1,])->assertConflict();
        $this->assertNull($document->fresh()->published_at);

        // Déjà en brouillon : rien ne change
        $this->putJson("{$url}/publication", ['published' => false, 'version' => 2,])->assertOk()->assertJsonPath('data.version', 2);
    }

    // Deux personnes ont ouvert la version 1 : la seconde n'écrase pas l'enregistrement de la première
    public function test_a_stale_version_is_refused(): void
    {
        $document = $this->document();
        $this->actingAsManager();
        $this->putJson("/api/documents/{$document->uuid}/content", ['content' => self::text('Première'), 'version' => 1,])->assertOk();

        $this->putJson("/api/documents/{$document->uuid}/content", ['content' => self::text('Seconde'), 'version' => 1,])->assertConflict();
        $this->putJson("/api/documents/{$document->uuid}", [
            'title'                => 'Autre',
            'document_category_id' => $this->category()->id,
            'version'              => 1,
        ])->assertConflict();

        $this->assertSame(self::text('Première'), $document->fresh()->content);
        $this->assertSame('Statuts', $document->fresh()->title);
    }

    public function test_a_published_document_cannot_become_empty(): void
    {
        $document = $this->document();
        $this->actingAsManager();

        $this->putJson("/api/documents/{$document->uuid}/content", ['content' => self::doc([]), 'version' => 1,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content' => 'Un document publié ne peut pas être vide.',]);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_refused(array $change, string $field): void
    {
        $this->actingAsManager();

        $this->postJson('/api/documents', ['title' => 'Statuts', 'document_category_id' => $this->category()->id, ...$change,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
        $this->assertSame(0, Document::count());
    }

    public static function invalidFields(): array
    {
        return [
            'titre vide'           => [['title' => ' ',], 'title',],
            'titre long'           => [['title' => str_repeat('a', 151),], 'title',],
            'description longue'   => [['description' => str_repeat('a', 501),], 'description',],
            'catégorie inconnue'   => [['document_category_id' => 999,], 'document_category_id',],
            'catégorie démesurée'  => [['document_category_id' => '9999999999999999999999',], 'document_category_id',],
            'événement inconnu'    => [['event_uuid' => '0b9f7f0e-3f0c-4a51-9c1e-6d1f0f0a0b0c',], 'event_uuid',],
            'contenu inconnu'      => [['content' => self::doc([['type' => 'script',],]),], 'content',],
            'contenu en texte'     => [['content' => '<p>a</p>',], 'content',],
            'contenu trop long'    => [['content' => self::text(str_repeat('a', 1048577)),], 'content',],
        ];
    }

    public function test_a_document_is_deleted(): void
    {
        $document = $this->document();
        $this->actingAsManager();

        $this->deleteJson("/api/documents/{$document->uuid}")->assertNoContent();
        $this->getJson("/api/documents/{$document->uuid}")->assertNotFound();
    }

    #[DataProvider('rolesWithoutTheRight')]
    public function test_an_account_without_the_right_writes_nothing(RoleName $role): void
    {
        $document = $this->document();
        $this->actingAsMember($role);

        // Le second UUID est inconnu : 403 avant tout 404
        foreach ([$document->uuid, (string) Str::uuid(),] as $uuid) {
            $this->putJson("/api/documents/{$uuid}", [])->assertForbidden();
            $this->putJson("/api/documents/{$uuid}/content", [])->assertForbidden();
            $this->postJson("/api/documents/{$uuid}/file", [])->assertForbidden();
            $this->putJson("/api/documents/{$uuid}/publication", [])->assertForbidden();
            $this->deleteJson("/api/documents/{$uuid}")->assertForbidden();
        }
        $this->postJson('/api/documents', [])->assertForbidden();
        $this->assertSame(1, Document::count());
    }

    public static function rolesWithoutTheRight(): array
    {
        return ['membre' => [RoleName::Member,], 'bureau' => [RoleName::Bureau,],];
    }

    public function test_the_admin_always_has_the_right(): void
    {
        $this->actingAsMember(RoleName::Admin);

        $this->postJson('/api/documents', ['title' => 'Statuts', 'document_category_id' => $this->category()->id,])->assertCreated();
    }

    public function test_guests_and_pending_accounts_are_refused(): void
    {
        $document = $this->document();
        $this->getJson('/api/documents')->assertUnauthorized();
        $this->getJson("/api/documents/{$document->uuid}")->assertUnauthorized();

        // Compte validé sans rôle
        $this->actingAs(User::factory()->create(), 'sanctum');
        $this->getJson('/api/documents')->assertForbidden();
    }

    public function test_an_unknown_document_gives_a_404(): void
    {
        $this->actingAsManager();
        $uuid = (string) Str::uuid();

        $this->getJson("/api/documents/{$uuid}")->assertNotFound();
        $this->getJson('/api/documents/12')->assertNotFound();
        $this->putJson("/api/documents/{$uuid}/content", ['content' => self::text('a'), 'version' => 1,])->assertNotFound();
        $this->deleteJson("/api/documents/{$uuid}")->assertNotFound();
        $this->assertSame(DocumentKind::Written, $this->document()->kind);
    }
}
