<?php

namespace Tests\Feature\Song;

use App\Enums\RoleName;
use App\Models\Song;
use App\Models\SongScore;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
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
        $this->assertStringStartsWith('/api/scores/'.$score->id.'/file?admin=1&expires=', $response->json('data.url'));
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
