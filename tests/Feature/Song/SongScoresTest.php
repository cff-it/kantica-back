<?php

namespace Tests\Feature\Song;

use App\Actions\Song\DeleteSongAction;
use App\Actions\Song\DeleteSongScoreAction;
use App\Actions\Song\StoreSongScoreAction;
use App\Enums\RoleName;
use App\Models\Song;
use App\Models\SongScore;
use App\Models\User;
use App\Repositories\SongScoreRepository;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Partitions d'un chant (KAN-100) : dépôt d'un PDF, JPEG ou PNG de 10 Mo au plus par l'admin, masquage, retrait ; tout
// membre les voit, sauf les masquées (l'admin seul) ; ouverture par une adresse signée de courte durée ; supprimer le chant
// retire ses fichiers
class SongScoresTest extends TestCase
{
    use RefreshDatabase;

    private Song $song;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->song = Song::create(['title' => 'Gloria',]);
    }

    public function test_the_admin_uploads_a_pdf_score(): void
    {
        $admin = $this->actingAsRole(RoleName::Admin);

        $response = $this->post("/api/songs/{$this->song->id}/scores", [
            'file' => UploadedFile::fake()->create('Gloria - SATB.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Gloria - SATB.pdf')
            ->assertJsonPath('data.mime', 'application/pdf')
            ->assertJsonPath('data.size', 200 * 1024)
            ->assertJsonPath('data.is_masked', false);

        $score = SongScore::findOrFail($response->json('data.id'));
        $this->assertSame($admin->id, $score->uploaded_by);
        $this->assertStringStartsWith('scores/'.$this->song->uuid.'/', $score->path);
        $this->assertStringEndsWith('.pdf', $score->path);
        Storage::disk('local')->assertExists($score->path);
        // Partition visible : adresse ordinaire, même pour l'admin (l'adresse « admin » est réservée aux partitions masquées)
        $this->assertStringStartsWith('/api/scores/'.$score->id.'/file?expires=', $response->json('data.url'));
    }

    // Le nom affiché est nettoyé (revue de la PR) : ni caractère de contrôle ni inversion du sens d'écriture, espaces
    // réduits ; guillemets et accents restent, et l'en-tête de l'onglet les porte sans erreur
    public function test_the_file_name_is_cleaned(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $id = $this->post("/api/songs/{$this->song->id}/scores", [
            'file' => self::upload(" Gloria\t\"de Angelis\"\u{202E}  – é\x07.pdf ", self::PDF),
        ], ['Accept' => 'application/json',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Gloria "de Angelis" – é.pdf')
            ->json('data.id');

        $empty = $this->post("/api/songs/{$this->song->id}/scores", [
            'file' => self::upload("\u{202E}\u{200B}", self::PDF),
        ], ['Accept' => 'application/json',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'partition.pdf');

        $this->app['auth']->forgetGuards();
        $url = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $id,], absolute: false);
        $disposition = (string) $this->get($url)->assertOk()->headers->get('Content-Disposition');

        $this->assertStringContainsString('filename="Gloria \\"de Angelis\\" - e.pdf"', $disposition);
        $this->assertStringContainsString("filename*=utf-8''Gloria%20%22de%20Angelis%22%20%E2%80%93%20%C3%A9.pdf", $disposition);
        $this->assertNotNull($empty->json('data.url'));
    }

    // Le fichier est rangé avant la transaction (il ne tient pas le verrou du chant, revue de la PR) : si la ligne n'est pas
    // écrite (ici, un déposant inconnu refusé par la clé étrangère), il est retiré
    public function test_the_file_is_removed_when_the_score_is_not_saved(): void
    {
        try {
            app(StoreSongScoreAction::class)($this->song->id, self::upload('Gloria.pdf', self::PDF), 'Gloria.pdf', 999999);
            $this->fail('Le dépôt aurait dû échouer.');
        } catch (QueryException) {
        }

        $this->assertSame(0, SongScore::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // Vrais fichiers (pas les faux de Laravel, dont le type vient du nom) : le type est lu dans le contenu
    public function test_images_are_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);

        foreach ([self::upload('page1.png', base64_decode(self::PNG)), self::upload('page2.jpg', base64_decode(self::JPEG)),] as $file) {
            $this->post("/api/songs/{$this->song->id}/scores", ['file' => $file,], ['Accept' => 'application/json',])
                ->assertCreated();
        }

        $this->assertSame(['image/png', 'image/jpeg',], SongScore::orderBy('id')->pluck('mime')->all());
    }

    /**
     * @return array<string, array{0: callable(): mixed, 1: string}>
     */
    public static function invalidFiles(): array
    {
        return [
            'aucun fichier'       => [fn () => null, 'Choisissez le fichier de la partition.',],
            'texte nommé en .pdf' => [fn () => self::upload('partition.pdf', 'Ceci est un texte, pas un PDF.'), 'La partition doit être un PDF, un JPEG ou un PNG.',],
            'exécutable' => [fn () => self::upload('partition.exe', 'MZ'.str_repeat("\0", 64)), 'La partition doit être un PDF, un JPEG ou un PNG.',],
            'document Word'       => [fn () => UploadedFile::fake()->create('partition.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), 'La partition doit être un PDF, un JPEG ou un PNG.',],
            'plus de 10 Mo'       => [fn () => UploadedFile::fake()->create('gros.pdf', 10241, 'application/pdf'), 'La partition ne peut pas dépasser 10 Mo.',],
        ];
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_files_are_refused(callable $file, string $message): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->post("/api/songs/{$this->song->id}/scores", ['file' => $file(),], ['Accept' => 'application/json',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => $message,]);

        $this->assertSame(0, SongScore::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_exactly_ten_megabytes_are_accepted(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->post("/api/songs/{$this->song->id}/scores", [
            'file' => UploadedFile::fake()->create('limite.pdf', 10240, 'application/pdf'),
        ], ['Accept' => 'application/json',])->assertCreated();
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

    // Dépôt, masquage et retrait sont réservés à l'admin ; le 403 passe avant le 404
    #[DataProvider('otherRoles')]
    public function test_only_the_admin_manages_the_scores(RoleName $role): void
    {
        $score = $this->score();
        $this->actingAsRole($role);

        $this->post("/api/songs/{$this->song->id}/scores", ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),], ['Accept' => 'application/json',])
            ->assertForbidden();
        $this->post('/api/songs/999/scores', [], ['Accept' => 'application/json',])->assertForbidden();
        $this->patchJson("/api/songs/{$this->song->id}/scores/{$score->id}", ['is_masked' => true,])->assertForbidden();
        $this->deleteJson("/api/songs/{$this->song->id}/scores/{$score->id}")->assertForbidden();

        $this->assertFalse($score->fresh()->is_masked);
    }

    public function test_an_unknown_song_or_score_gives_a_404(): void
    {
        $other = Song::create(['title' => 'Kyrie',]);
        $score = $this->score($other);
        $this->actingAsRole(RoleName::Admin);

        $this->post('/api/songs/999/scores', ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),], ['Accept' => 'application/json',])
            ->assertNotFound();
        $this->patchJson("/api/songs/{$this->song->id}/scores/{$score->id}", ['is_masked' => true,])->assertNotFound();
        $this->deleteJson("/api/songs/{$this->song->id}/scores/{$score->id}")->assertNotFound();
        $this->patchJson("/api/songs/{$this->song->id}/scores/999", ['is_masked' => true,])->assertNotFound();
        $this->assertModelExists($score);
    }

    public function test_the_admin_masks_and_shows_a_score(): void
    {
        $score = $this->score();
        $this->actingAsRole(RoleName::Admin);

        $this->patchJson("/api/songs/{$this->song->id}/scores/{$score->id}", ['is_masked' => true,])
            ->assertOk()
            ->assertJsonPath('data.is_masked', true);
        $this->patchJson("/api/songs/{$this->song->id}/scores/{$score->id}", ['is_masked' => false,])
            ->assertOk()
            ->assertJsonPath('data.is_masked', false);
        $this->patchJson("/api/songs/{$this->song->id}/scores/{$score->id}", ['is_masked' => 'peut-être',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_masked' => 'Indiquez si la partition est masquée.',]);
    }

    public function test_the_admin_removes_a_score_and_its_file(): void
    {
        $score = $this->score();
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/songs/{$this->song->id}/scores/{$score->id}")->assertNoContent();

        $this->assertModelMissing($score);
        Storage::disk('local')->assertMissing($score->path);
    }

    // Supprimer le chant retire ses partitions et leurs fichiers
    public function test_deleting_the_song_removes_its_files(): void
    {
        $first = $this->score();
        $second = $this->score(null, true);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/songs/{$this->song->id}")->assertNoContent();

        $this->assertSame(0, SongScore::count());
        Storage::disk('local')->assertMissing($first->path);
        Storage::disk('local')->assertMissing($second->path);
    }

    // Les fichiers ne partent qu'une fois la suppression validée (revue de la PR) : dans une transaction annulée, le chant et
    // ses partitions reviennent avec leurs fichiers
    public function test_the_files_stay_when_the_deletion_is_rolled_back(): void
    {
        $kept = $this->score();
        $removed = $this->score();

        DB::beginTransaction();
        app(DeleteSongScoreAction::class)($this->song->id, $removed->id);
        app(DeleteSongAction::class)($this->song->id);
        DB::rollBack();

        $this->assertModelExists($this->song);
        $this->assertSame(2, SongScore::count());
        Storage::disk('local')->assertExists([$kept->path, $removed->path,]);
    }

    // Dans une transaction englobante, les fichiers partent à sa validation, pas avant
    public function test_the_files_are_removed_once_the_deletion_is_committed(): void
    {
        $removed = $this->score();
        $other = Song::create(['title' => 'Kyrie',]);
        $deleted = $this->score($other);

        DB::transaction(function () use ($removed, $other, $deleted) {
            app(DeleteSongScoreAction::class)($this->song->id, $removed->id);
            app(DeleteSongAction::class)($other->id);

            Storage::disk('local')->assertExists([$removed->path, $deleted->path,]);
        });

        Storage::disk('local')->assertMissing([$removed->path, $deleted->path,]);
        $this->assertModelMissing($other);
    }

    // Un fichier qui ne part pas du disque (S3 ou volume indisponible) ne bloque rien, mais laisse une trace (revue de la PR)
    public function test_a_file_that_cannot_be_removed_is_logged(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->once()->with(['scores/a.pdf',])->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        Log::spy();

        app(SongScoreRepository::class)->deleteFiles(['scores/a.pdf',]);

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Partitions : fichiers non supprimés du disque.', ['disk' => 'local', 'paths' => ['scores/a.pdf',],]);
    }

    // Un membre voit les partitions, sauf les masquées ; l'admin les voit toutes
    public function test_members_do_not_see_masked_scores(): void
    {
        $visible = $this->score();
        $this->score(null, true);

        $this->actingAsRole(RoleName::Member);
        $this->getJson("/api/songs/{$this->song->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.scores')
            ->assertJsonPath('data.scores.0.id', $visible->id);

        $this->actingAsRole(RoleName::Admin);
        $this->getJson("/api/songs/{$this->song->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.scores')
            ->assertJsonPath('data.scores.1.is_masked', true);
    }

    // L'adresse signée ouvre le fichier sans jeton, dans l'onglet, sous son nom d'origine
    public function test_the_signed_url_opens_the_file(): void
    {
        $score = $this->score();
        $this->actingAsRole(RoleName::Member);
        $url = $this->getJson("/api/songs/{$this->song->id}")->json('data.scores.0.url');
        $this->app['auth']->forgetGuards();

        $response = $this->get($url)->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Gloria.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('%PDF', $response->streamedContent());
        // Pas de cache : une partition masquée ou retirée ne reste pas ouverte dans le navigateur (revue de la PR)
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        // Lu sous le type relevé au dépôt, jamais deviné par le navigateur (revue de la PR)
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_an_unsigned_tampered_or_expired_url_is_refused(): void
    {
        $score = $this->score();
        $url = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id,], absolute: false);

        $this->get("/api/scores/{$score->id}/file")->assertForbidden();
        $this->get(str_replace('signature=', 'signature=0', $url))->assertForbidden();
        $this->get(str_replace("/scores/{$score->id}/", '/scores/999/', $url))->assertForbidden();
        $this->get(str_replace('expires=', 'admin=1&expires=', $url))->assertForbidden();

        $this->travel(2)->hours();
        $this->get($url)->assertForbidden();
    }

    // Une partition masquée ne s'ouvre que par une adresse émise pour l'admin
    public function test_a_masked_score_opens_only_with_an_address_issued_for_the_admin(): void
    {
        $score = $this->score(null, true);
        $member = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id,], absolute: false);
        $admin = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id, 'admin' => 1,], absolute: false);

        $this->get($member)->assertNotFound();
        $this->get($admin)->assertOk();
    }

    // L'adresse émise pour l'admin ouvre le fichier à qui la détient (revue de la PR) : elle n'est posée que sur une partition
    // masquée et ne vaut que 10 minutes ; celle d'une partition visible reste ordinaire, valable 2 heures
    public function test_the_address_issued_for_the_admin_is_short_lived(): void
    {
        $this->score();
        $this->score(null, true);
        $this->actingAsRole(RoleName::Admin);
        [$visible, $masked,] = $this->getJson("/api/songs/{$this->song->id}")->json('data.scores');
        $this->app['auth']->forgetGuards();

        $this->assertStringNotContainsString('admin=1', $visible['url']);
        $this->assertStringContainsString('admin=1', $masked['url']);

        $this->travel(9)->minutes();
        $this->get($masked['url'])->assertOk();

        $this->travel(2)->minutes();
        $this->get($masked['url'])->assertForbidden();
        $this->get($visible['url'])->assertOk();
    }

    public function test_a_missing_file_gives_a_404(): void
    {
        $score = $this->score();
        Storage::disk('local')->delete($score->path);
        $url = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id,], absolute: false);

        $this->get($url)->assertNotFound();
    }

    // Les ouvertures sont limitées à 60 par minute et par adresse
    public function test_the_openings_are_throttled(): void
    {
        $score = $this->score();
        $url = URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id,], absolute: false);

        foreach (range(1, 60) as $attempt) {
            $this->get($url)->assertOk();
        }

        $this->get($url)->assertTooManyRequests();
    }

    // Ouverte dans un nouvel onglet, une partition qui ne s'ouvre pas le dit en français, en texte simple, et non par la page
    // d'erreur anglaise de Laravel : lien expiré ou altéré, partition retirée ou masquée, trop d'ouvertures
    public function test_an_opening_error_is_explained_in_french(): void
    {
        $score = $this->score();
        $masked = $this->score(null, true);
        $url = fn (SongScore $score) => URL::temporarySignedRoute('scores.file', now()->addHour(), ['score' => $score->id,], absolute: false);

        $expired = $this->get(str_replace('signature=', 'signature=0', $url($score)))
            ->assertForbidden()
            ->assertContent('Ce lien de partition a expiré ou n\'est pas valide : rechargez la page du chant dans Kantica, puis rouvrez la partition.');
        $this->assertSame('text/plain; charset=UTF-8', $expired->headers->get('Content-Type'));

        $this->get($url($masked))
            ->assertNotFound()
            ->assertContent('Cette partition n\'est plus disponible : elle a été retirée ou masquée.');

        foreach (range(1, 60) as $attempt) {
            $this->get($url($score));
        }

        $this->get($url($score))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertContent('Trop de partitions ouvertes en une minute : réessayez dans un instant.');

        // Les autres routes gardent leur rendu habituel
        $this->getJson('/api/songs/999999')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    // La liste donne la première partition visible pour le bouton « Partition », jamais une masquée
    public function test_the_list_gives_the_first_visible_score(): void
    {
        $this->score(null, true);
        $visible = $this->score();
        Song::create(['title' => 'Kyrie',]);
        $this->actingAsRole(RoleName::Admin);

        $response = $this->getJson('/api/songs')->assertOk();

        $response->assertJsonPath('data.0.first_score.id', $visible->id);
        $response->assertJsonPath('data.0.first_score.name', 'Gloria.pdf');
        $this->assertStringStartsWith('/api/scores/'.$visible->id.'/file?expires=', $response->json('data.0.first_score.url'));
        $response->assertJsonPath('data.1.first_score', null);
    }

    // Image PNG et JPEG d'un pixel : le type est reconnu sur leur signature
    private const string PDF = "%PDF-1.4\n% partition de test\n";

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const string JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP////////////////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    // Un vrai fichier déposé : son type est lu dans son contenu (finfo), comme en production
    private static function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'score');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function score(?Song $song = null, bool $masked = false): SongScore
    {
        $song ??= $this->song;
        $path = 'scores/'.$song->uuid.'/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% partition de test\n");

        return SongScore::create([
            'song_id'       => $song->id,
            'original_name' => 'Gloria.pdf',
            'path'          => $path,
            'mime'          => 'application/pdf',
            'size'          => 30,
            'is_masked'     => $masked,
        ]);
    }

    private function actingAsRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);

        return $user;
    }
}
