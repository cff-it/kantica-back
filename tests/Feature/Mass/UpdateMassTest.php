<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\CreateMassAction;
use App\DTOs\Mass\MassDTO;
use App\Enums\LiturgicalCycle;
use App\Enums\MassStatus;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// PUT /api/masses/{mass} (KAN-21) : date, nom liturgique et cycle d'une messe, pour les trois rôles, quel que soit son
// créateur. Aucun écran ne l'appelle encore (pas de maquette)
class UpdateMassTest extends TestCase
{
    use RefreshDatabase;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->mass = app(CreateMassAction::class)(
            new MassDTO(CarbonImmutable::parse('2026-11-29'), '1er dimanche de l\'Avent', LiturgicalCycle::B),
            $this->userWithRole(RoleName::Member),
        )->mass;
        $this->mass->update(['notes' => 'Chorale au complet',]);
        $this->mass->forceFill(['status' => MassStatus::Ready,])->save();
    }

    #[DataProvider('roles')]
    public function test_every_role_updates_a_mass_created_by_someone_else(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->putJson("/api/masses/{$this->mass->uuid}", $this->payload())
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonPath('data.date', '2027-03-28')
            ->assertJsonPath('data.liturgical_name', 'Dimanche de Pâques')
            ->assertJsonPath('data.prayer_cycle', 'A')
            ->assertJsonPath('data.liturgical_season', 'easter')
            // La messe seule, sans ses parties ni leurs comptes (relations chargées par la création et par la liste)
            ->assertJsonMissingPath('data.parts')
            ->assertJsonMissingPath('data.parts_count');

        $mass = $this->mass->fresh();
        $this->assertSame('2027-03-28', $mass->date->toDateString());
        $this->assertSame('Dimanche de Pâques', $mass->liturgical_name);
        $this->assertSame(LiturgicalCycle::A, $mass->prayer_cycle);
        // Créateur, notes, statut du programme (KAN-110) et parties ne changent pas
        $this->assertSame($this->mass->created_by, $mass->created_by);
        $this->assertSame('Chorale au complet', $mass->notes);
        $this->assertSame(MassStatus::Ready, $mass->status);
        $this->assertSame(21, $mass->parts()->count());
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

    // Mêmes règles qu'à la création (MassRequest)
    public function test_invalid_fields_are_refused(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->putJson("/api/masses/{$this->mass->uuid}", ['date' => '2027-02-30', 'prayer_cycle' => 'D',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'date'            => 'La date est invalide.',
                'liturgical_name' => 'Le nom liturgique est obligatoire.',
                'prayer_cycle'    => 'Le cycle doit être A, B ou C.',
            ]);

        $this->assertSame('1er dimanche de l\'Avent', $this->mass->fresh()->liturgical_name);
    }

    // La messe est lue avant la validation : une messe inconnue donne un 404, même avec des champs invalides
    public function test_an_unknown_mass_is_not_found(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->putJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d', $this->payload())->assertNotFound();
        $this->putJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d', [])->assertNotFound();
    }

    // `{mass}` est un UUID depuis KAN-105 : toute autre forme, numéro de la messe compris, donne un 404
    public function test_an_address_that_is_not_a_uuid_is_not_found(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->putJson('/api/masses/abc', $this->payload())->assertNotFound();
        $this->putJson('/api/masses/9999999999999999999', $this->payload())->assertNotFound();
        $this->putJson("/api/masses/{$this->mass->id}", $this->payload())->assertNotFound();
    }

    // Le rôle est contrôlé sur la route, avec la classe : un compte sans rôle reçoit un 403, même pour une messe inconnue
    public function test_an_account_without_role_cannot_update_a_mass(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson("/api/masses/{$this->mass->uuid}", $this->payload())->assertForbidden();
        $this->putJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d', $this->payload())->assertForbidden();

        $this->assertSame('1er dimanche de l\'Avent', $this->mass->fresh()->liturgical_name);
    }

    public function test_a_guest_cannot_update_a_mass(): void
    {
        $this->putJson("/api/masses/{$this->mass->uuid}", $this->payload())->assertUnauthorized();
    }

    /**
     * @return array<string, string>
     */
    private function payload(): array
    {
        return [
            'date'            => '2027-03-28',
            'liturgical_name' => 'Dimanche de Pâques',
            'prayer_cycle'    => 'A',
        ];
    }

    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }
}
