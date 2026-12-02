<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET /api/liturgical-days/{date} (KAN-109) : le nom du jour selon l'AELF, que « Nouvelle messe » propose
class LiturgicalDayTest extends TestCase
{
    use AelfPayloads;
    use ComposesMasses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        config(['kantica.aelf.enabled' => true,]);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_proposed_name(RoleName $role): void
    {
        Sanctum::actingAs($this->userWithRole($role));
        Http::fake([self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),]);

        $this->getJson('/api/liturgical-days/2026-12-06')
            ->assertOk()
            ->assertExactJson(['data' => ['date' => '2026-12-06', 'name' => '2e dimanche de l\'Avent',],]);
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

    // Une messe dominicale du samedi prend le dimanche ; sans la case, le samedi
    public function test_a_sunday_mass_on_saturday_takes_the_sunday(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        Http::fake([
            self::AELF.'2026-12-06/afrique' => Http::response($this->aelfPayload()),
            self::AELF.'2026-12-05/afrique' => Http::response($this->aelfPayload(['jour_liturgique_nom' => 'de la férie', 'jour' => 'samedi', 'semaine' => '1ère Semaine de l\'Avent',])),
        ]);

        $this->getJson('/api/liturgical-days/2026-12-05?is_sunday_mass=1')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-06')
            ->assertJsonPath('data.name', '2e dimanche de l\'Avent');
        $this->getJson('/api/liturgical-days/2026-12-05?is_sunday_mass=0')
            ->assertOk()
            ->assertJsonPath('data.name', 'Samedi de la 1re semaine de l\'Avent');
    }

    public function test_aelf_down_gives_a_503(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        Http::fake([self::AELF.'*' => Http::response('Erreur', 502),]);

        $this->getJson('/api/liturgical-days/2026-12-06')->assertStatus(503)->assertJsonPath('code', 'AELF_UNAVAILABLE');
    }

    public function test_an_invalid_date_is_refused(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        Http::fake();

        $this->getJson('/api/liturgical-days/2026-02-30')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date' => 'La date est invalide.',]);
        $this->getJson('/api/liturgical-days/1999-12-31')->assertUnprocessable();
        $this->getJson('/api/liturgical-days/demain')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_an_account_without_role_or_a_guest(): void
    {
        Http::fake();
        $this->getJson('/api/liturgical-days/2026-12-06')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/liturgical-days/2026-12-06')->assertForbidden();
        Http::assertNothingSent();
    }
}
