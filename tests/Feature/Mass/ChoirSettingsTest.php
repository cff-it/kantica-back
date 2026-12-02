<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\ChoirSetting;
use App\Models\Mass;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET et PATCH /api/choir-settings (KAN-106) : réglages de la chorale, lus par les trois rôles, réglés par l'admin et la
// secrétaire ; pour l'instant l'heure habituelle des messes (`mass_time`)
class ChoirSettingsTest extends TestCase
{
    use ComposesMasses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Rien n'est réglé au départ : aucune heure habituelle
    #[DataProvider('roles')]
    public function test_every_role_reads_the_settings(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->getJson('/api/choir-settings')->assertOk()->assertExactJson(['data' => ['mass_time' => null, 'aelf_zone' => 'afrique',],]);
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

    #[DataProvider('managers')]
    public function test_the_admin_and_the_secretary_set_the_usual_time(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));

        $this->patchJson('/api/choir-settings', ['mass_time' => '10:30',])->assertOk()->assertJsonPath('data.mass_time', '10:30');
        $this->getJson('/api/choir-settings')->assertJsonPath('data.mass_time', '10:30');

        // Remplacée, puis retirée
        $this->patchJson('/api/choir-settings', ['mass_time' => '09:00',])->assertJsonPath('data.mass_time', '09:00');
        $this->patchJson('/api/choir-settings', ['mass_time' => null,])->assertOk()->assertJsonPath('data.mass_time', null);
        $this->assertSame(1, ChoirSetting::count());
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

    public function test_a_member_cannot_set_the_usual_time(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->patchJson('/api/choir-settings', ['mass_time' => '10:30',])->assertForbidden();
        $this->assertSame(0, ChoirSetting::count());
    }

    // Sans clé, rien ne change ; la réponse donne les réglages
    public function test_an_empty_update_changes_nothing(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->patchJson('/api/choir-settings', ['mass_time' => '10:30',]);

        $this->patchJson('/api/choir-settings', [])->assertOk()->assertJsonPath('data.mass_time', '10:30');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidSettings(): array
    {
        $time = 'L\'heure doit être au format HH:MM (de 00:00 à 23:59).';

        return [
            'heure sans zéro'  => [['mass_time' => '9:30',], 'mass_time', $time,],
            'heure 24:00'      => [['mass_time' => '24:00',], 'mass_time', $time,],
            'texte'            => [['mass_time' => 'dix heures',], 'mass_time', $time,],
            'nombre'           => [['mass_time' => 10,], 'mass_time', $time,],
            'réglage inconnu'  => [['couleur' => 'bleu',], 'couleur', 'Ce réglage n\'existe pas.',],
            'calendrier'       => [['aelf_zone' => 'madagascar',], 'aelf_zone', 'Ce calendrier liturgique n\'existe pas.',],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_are_refused(array $payload, string $field, string $message): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->patchJson('/api/choir-settings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(0, ChoirSetting::count());
    }

    // Changer l'heure habituelle ne touche pas les messes déjà créées
    public function test_changing_the_usual_time_keeps_the_existing_masses(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($admin);
        $this->patchJson('/api/choir-settings', ['mass_time' => '10:00',]);
        $mass = $this->createMass($admin);

        $this->patchJson('/api/choir-settings', ['mass_time' => '08:30',])->assertOk();

        $this->assertSame('10:00', $mass->fresh()->time);
        $this->assertSame('08:30', $this->createMass($admin, '2026-12-06')->time);
    }

    // L'upsert passe par le constructeur de requêtes d'Eloquent : il pose `created_at` à la création, `updated_at` à chaque
    // enregistrement (revue de la PR)
    public function test_saving_a_setting_stamps_its_dates(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->travelTo('2026-12-01 08:00:00');
        $this->patchJson('/api/choir-settings', ['mass_time' => '10:00',])->assertOk();
        $this->travelTo('2026-12-02 09:30:00');
        $this->patchJson('/api/choir-settings', ['mass_time' => '18:00',])->assertOk();

        $setting = ChoirSetting::query()->findOrFail('mass_time');
        $this->assertSame('2026-12-01 08:00:00', $setting->created_at->toDateTimeString());
        $this->assertSame('2026-12-02 09:30:00', $setting->updated_at->toDateTimeString());
    }

    // Une valeur rangée invalide (écriture hors de l'application) se lit comme l'absence de réglage
    public function test_an_invalid_stored_value_reads_as_no_setting(): void
    {
        DB::table('choir_settings')->insert(['key' => 'mass_time', 'value' => json_encode('25:99'), 'created_at' => now(), 'updated_at' => now(),]);
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson('/api/choir-settings')->assertJsonPath('data.mass_time', null);
        $this->postJson('/api/masses', ['date' => '2026-11-29', 'liturgical_name' => 'Messe', 'prayer_cycle' => 'B',])
            ->assertCreated()
            ->assertJsonPath('data.time', null);
        $this->assertSame(1, Mass::count());
    }

    public function test_an_account_without_role_a_pending_account_or_a_guest_cannot_reach_the_settings(): void
    {
        $this->getJson('/api/choir-settings')->assertUnauthorized();
        $this->patchJson('/api/choir-settings', ['mass_time' => '10:00',])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/choir-settings')->assertForbidden();
        $this->patchJson('/api/choir-settings', ['mass_time' => '10:00',])->assertForbidden();

        $pending = User::factory()->create(['status' => UserStatus::Pending,]);
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/choir-settings')->assertForbidden();
    }
}
