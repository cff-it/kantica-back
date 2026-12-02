<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSong;
use App\Models\MassSongSection;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// PUT /api/masses/{mass}/parts/{part}/song (KAN-7) : un cantique par partie, associé ou remplacé, avec l'ordre de chant par
// défaut (celui du répertoire). La réponse est la messe composée
class AssignSongToMassPartTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    private User $member;

    private Mass $mass;

    private MassPart $entry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
        $this->entry = $this->part($this->mass, 'Chant d\'entrée');
    }

    public function test_a_song_is_assigned_with_the_repertoire_order(): void
    {
        $song = $this->venezDivinMessie();
        Sanctum::actingAs($this->member);

        $this->putJson($this->url(), ['song_id' => $song->id,])
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.parts.0.song.title', 'Venez, divin Messie')
            ->assertJsonPath('data.parts.0.summary', 'R · C1 · C2 · C3')
            ->assertJsonPath('data.parts.1.song', null);

        $massSong = MassSong::where('mass_part_id', $this->entry->id)->sole();
        $this->assertSame($song->id, $massSong->song_id);
        $order = MassSongSection::where('mass_song_id', $massSong->id)->orderBy('position')->get();
        $this->assertSame($song->sections->pluck('id')->all(), $order->pluck('song_section_id')->all());
        $this->assertSame([0, 1, 2, 3,], $order->pluck('position')->all());
        $this->assertSame([true, true, true, true,], $order->pluck('selected')->all());
    }

    // « Changer » : un seul cantique par partie, l'ancien part avec son ordre de chant
    public function test_another_song_replaces_the_previous_one(): void
    {
        $first = $this->venezDivinMessie();
        $second = $this->createSong('Rorate caeli', [[SectionType::Chorus,], [SectionType::Verse,],]);
        Sanctum::actingAs($this->member);

        $this->putJson($this->url(), ['song_id' => $first->id,])->assertOk();
        $this->putJson($this->url(), ['song_id' => $second->id,])
            ->assertOk()
            ->assertJsonPath('data.parts.0.song.title', 'Rorate caeli')
            ->assertJsonPath('data.parts.0.summary', 'R · C1');

        $this->assertSame([$second->id,], MassSong::where('mass_part_id', $this->entry->id)->pluck('song_id')->all());
        $this->assertSame(2, MassSongSection::count());
        // Le cantique du répertoire n'est pas touché
        $this->assertCount(4, $first->fresh()->sections);
    }

    // Choisir de nouveau le même cantique ne réinitialise pas un ordre réglé (KAN-17)
    public function test_choosing_the_same_song_again_keeps_its_order(): void
    {
        $song = $this->venezDivinMessie();
        Sanctum::actingAs($this->member);
        $this->putJson($this->url(), ['song_id' => $song->id,])->assertOk();
        $sections = $song->sections->pluck('id')->all();
        $this->putJson($this->url('sections'), ['items' => [
            ['section_id' => $sections[0], 'selected' => true,],
            ['section_id' => $sections[1], 'selected' => true,],
            ['section_id' => $sections[0], 'selected' => true,],
            ['section_id' => $sections[2], 'selected' => true,],
            ['section_id' => $sections[3], 'selected' => false,],
        ],])->assertOk();

        $this->putJson($this->url(), ['song_id' => $song->id,])
            ->assertOk()
            ->assertJsonPath('data.parts.0.summary', 'R · C1 · R · C2');

        $this->assertSame(5, MassSongSection::count());
    }

    public function test_a_song_without_sections_gets_an_empty_order(): void
    {
        $song = $this->createSong('Kyrie XVII');
        Sanctum::actingAs($this->member);

        $this->putJson($this->url(), ['song_id' => $song->id,])
            ->assertOk()
            ->assertJsonPath('data.parts.0.song.title', 'Kyrie XVII')
            ->assertJsonPath('data.parts.0.order', [])
            ->assertJsonPath('data.parts.0.summary', '');
    }

    #[DataProvider('invalidSongs')]
    public function test_an_invalid_song_is_refused(array $body, string $message): void
    {
        Sanctum::actingAs($this->member);

        $this->putJson($this->url(), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['song_id' => $message,]);

        $this->assertDatabaseCount('mass_songs', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSongs(): array
    {
        return [
            'absent'      => [[], 'Choisissez un chant.',],
            'pas entier'  => [['song_id' => 'abc',], 'Le chant est invalide.',],
            'inexistant'  => [['song_id' => 999,], 'Ce chant n\'existe pas.',],
            'zéro'        => [['song_id' => 0,], 'Ce chant n\'existe pas.',],
            // Au-delà de 18 chiffres : 422, pas une erreur 500 sur la colonne `bigint` (revue de la PR)
            'trop grand'  => [['song_id' => PHP_INT_MAX,], 'Ce chant n\'existe pas.',],
        ];
    }

    // La partie doit appartenir à la messe : celle d'une autre messe donne un 404, comme une partie ou une messe inconnues
    public function test_a_part_of_another_mass_is_not_found(): void
    {
        $other = $this->createMass($this->member, '2026-12-06');
        $song = $this->venezDivinMessie();
        Sanctum::actingAs($this->member);

        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$this->part($other, 'Chant d\'entrée')->id}/song", ['song_id' => $song->id,])
            ->assertNotFound();
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/999/song", ['song_id' => $song->id,])->assertNotFound();
        $this->putJson("/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/parts/{$this->entry->id}/song", ['song_id' => $song->id,])->assertNotFound();

        $this->assertDatabaseCount('mass_songs', 0);
    }

    #[DataProvider('roles')]
    public function test_every_role_composes_a_mass_created_by_someone_else(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->putJson($this->url(), ['song_id' => $this->venezDivinMessie()->id,])->assertOk();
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

    // Le rôle est contrôlé sur la route, avec la classe : 403 même pour une partie inconnue
    public function test_an_account_without_role_cannot_compose(): void
    {
        $song = $this->venezDivinMessie();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson($this->url(), ['song_id' => $song->id,])->assertForbidden();
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/999/song", ['song_id' => $song->id,])->assertForbidden();

        $this->assertDatabaseCount('mass_songs', 0);
    }

    public function test_a_pending_member_cannot_compose(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->putJson($this->url(), ['song_id' => $this->venezDivinMessie()->id,])
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    public function test_a_guest_cannot_compose(): void
    {
        $this->putJson($this->url(), ['song_id' => $this->venezDivinMessie()->id,])->assertUnauthorized();
    }

    private function url(string $suffix = 'song'): string
    {
        return "/api/masses/{$this->mass->uuid}/parts/{$this->entry->id}/{$suffix}";
    }
}
