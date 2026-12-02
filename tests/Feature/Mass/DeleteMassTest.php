<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\CreateMassAction;
use App\DTOs\Mass\MassDTO;
use App\Enums\LiturgicalCycle;
use App\Enums\RoleName;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassRole;
use App\Models\MassRoleAssignment;
use App\Models\MassSong;
use App\Models\MassSongSection;
use App\Models\Song;
use App\Models\SongSection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// DELETE /api/masses/{mass} (KAN-21) : le créateur de la messe ou l'admin (décision du cadrage, 30 novembre 2026). La messe
// part avec ses parties, leurs cantiques, les ordres de sections et les rôles. Aucun écran ne l'appelle encore
class DeleteMassTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->creator = $this->userWithRole(RoleName::Member);
        $this->mass = app(CreateMassAction::class)(
            new MassDTO(CarbonImmutable::parse('2026-11-29'), '1er dimanche de l\'Avent', LiturgicalCycle::B),
            $this->creator,
        )->mass;
    }

    public function test_the_creator_deletes_the_mass_with_its_composition(): void
    {
        $song = Song::create(['title' => 'Venez, divin Messie',]);
        $section = SongSection::create([
            'song_id'  => $song->id,
            'type'     => SectionType::Chorus,
            'lyrics'   => 'Venez, divin Messie, sauver nos jours infortunés',
            'position' => 1,
        ]);
        $massSong = MassSong::create(['mass_part_id' => $this->mass->parts()->first()->id, 'song_id' => $song->id,]);
        MassSongSection::create(['mass_song_id' => $massSong->id, 'song_section_id' => $section->id, 'position' => 1,]);
        // Le rôle « Animation » existe déjà (migration de KAN-26, nom unique)
        $role = MassRole::query()->firstOrCreate(['name' => 'Animation',]);
        MassRoleAssignment::create(['user_id' => $this->creator->id, 'mass_id' => $this->mass->id, 'mass_role_id' => $role->id,]);
        Sanctum::actingAs($this->creator);

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertNoContent();

        $this->assertModelMissing($this->mass);
        $this->assertDatabaseCount('mass_parts', 0);
        $this->assertDatabaseCount('mass_songs', 0);
        $this->assertDatabaseCount('mass_song_sections', 0);
        $this->assertDatabaseCount('mass_role_assignments', 0);
        // Le répertoire, la structure des messes (KAN-107) et les rôles de messe restent
        $this->assertModelExists($song);
        $this->assertModelExists($section);
        $this->assertModelExists($role);
        $this->assertDatabaseCount('mass_part_types', 21);
    }

    public function test_another_member_cannot_delete_the_mass(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertForbidden();

        $this->assertModelExists($this->mass);
        $this->assertDatabaseCount('mass_parts', 21);
    }

    public function test_a_secretary_cannot_delete_a_mass_she_did_not_create(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Secretary));

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertForbidden();

        $this->assertModelExists($this->mass);
    }

    public function test_a_secretary_deletes_a_mass_she_created(): void
    {
        $secretary = $this->userWithRole(RoleName::Secretary);
        $mass = app(CreateMassAction::class)(
            new MassDTO(CarbonImmutable::parse('2026-12-06'), '2e dimanche de l\'Avent', LiturgicalCycle::B),
            $secretary,
        )->mass;
        Sanctum::actingAs($secretary);

        $this->deleteJson("/api/masses/{$mass->uuid}")->assertNoContent();

        $this->assertModelMissing($mass);
        $this->assertModelExists($this->mass);
    }

    public function test_an_admin_deletes_any_mass(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertNoContent();

        $this->assertModelMissing($this->mass);
    }

    // Une messe sans créateur (créée avant KAN-21) ne se supprime que par l'admin
    public function test_a_mass_without_creator_is_deleted_by_the_admin_only(): void
    {
        $this->mass->update(['created_by' => null,]);

        Sanctum::actingAs($this->creator);
        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertNoContent();
    }

    // Le compte du créateur supprimé : la messe reste, sans créateur
    public function test_the_mass_remains_when_its_creator_is_deleted(): void
    {
        $this->creator->delete();

        $this->assertModelExists($this->mass);
        $this->assertNull($this->mass->fresh()->created_by);
    }

    // Le créateur doit garder un rôle : sans rôle, la route le refuse
    public function test_a_creator_without_role_cannot_delete_the_mass(): void
    {
        $this->creator->syncRoles([]);
        Sanctum::actingAs($this->creator);

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertForbidden();

        $this->assertModelExists($this->mass);
    }

    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->creator);
        $this->deleteJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')->assertNotFound();
        $this->deleteJson('/api/masses/abc')->assertNotFound();

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->deleteJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')->assertNotFound();
    }

    // Le rôle est contrôlé sur la route, avec la classe : un compte sans rôle reçoit un 403, même pour une messe inconnue
    public function test_the_role_is_checked_before_the_mass_exists(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertForbidden();
        $this->deleteJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d')->assertForbidden();
    }

    public function test_a_guest_cannot_delete_a_mass(): void
    {
        $this->deleteJson("/api/masses/{$this->mass->uuid}")->assertUnauthorized();

        $this->assertModelExists($this->mass);
    }

    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }
}
