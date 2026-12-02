<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// DELETE /api/masses/{mass}/parts/{part}/song (KAN-7) : la partie redevient vide, son ordre de chant part avec le cantique.
// La réponse est la messe composée
class RemoveSongFromMassPartTest extends TestCase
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
        Sanctum::actingAs($this->member);
    }

    public function test_the_song_is_removed_with_its_order(): void
    {
        $song = $this->venezDivinMessie();
        $kyrie = $this->createSong('Kyrie XVII');
        $this->putJson($this->url(), ['song_id' => $song->id,])->assertOk();
        $this->putJson("/api/masses/{$this->mass->uuid}/parts/{$this->part($this->mass, 'Kyrie')->id}/song", ['song_id' => $kyrie->id,])
            ->assertOk();

        $this->deleteJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.parts.0.song', null)
            ->assertJsonPath('data.parts.0.order', [])
            ->assertJsonPath('data.parts.1.song.title', 'Kyrie XVII');

        $this->assertDatabaseMissing('mass_songs', ['mass_part_id' => $this->entry->id,]);
        $this->assertDatabaseCount('mass_song_sections', 0);
        // Le cantique reste au répertoire, avec ses sections
        $this->assertCount(4, $song->fresh()->sections);
    }

    // Retirer le cantique d'une partie vide ne change rien
    public function test_removing_from_an_empty_part_is_harmless(): void
    {
        $this->deleteJson($this->url())->assertOk()->assertJsonPath('data.parts.0.song', null);
    }

    public function test_a_part_of_another_mass_is_not_found(): void
    {
        $other = $this->createMass($this->member, '2026-12-06');
        $this->putJson("/api/masses/{$other->uuid}/parts/{$this->part($other, 'Chant d\'entrée')->id}/song", ['song_id' => $this->venezDivinMessie()->id,])
            ->assertOk();

        $this->deleteJson("/api/masses/{$this->mass->uuid}/parts/{$this->part($other, 'Chant d\'entrée')->id}/song")->assertNotFound();

        $this->assertDatabaseCount('mass_songs', 1);
    }

    public function test_an_account_without_role_cannot_remove_a_song(): void
    {
        $this->putJson($this->url(), ['song_id' => $this->venezDivinMessie()->id,])->assertOk();
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson($this->url())->assertForbidden();

        $this->assertDatabaseCount('mass_songs', 1);
    }

    private function url(): string
    {
        return "/api/masses/{$this->mass->uuid}/parts/{$this->entry->id}/song";
    }
}
