<?php

namespace Tests\Feature\Mass;

use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// POST /api/masses (KAN-21, US-16) : tout membre validé crée une messe (date, nom liturgique, cycle), qui reçoit la copie de
// la structure des messes (KAN-107), éléments vides, dans leur ordre
class CreateMassTest extends TestCase
{
    use RefreshDatabase;

    // Structure de départ de la CFF (KAN-107)
    private const array PARTS = [
        'Chant d\'entrée', 'Kyrie', 'Gloria', '1re lecture', 'Psaume', '2e lecture', 'Acclamation', 'Évangile', 'Credo',
        'Prière universelle', 'Quête', 'Offertoire', 'Sanctus', 'Anamnèse', 'Pater noster', 'Paix', 'Agnus Dei',
        'Communion (chant 1)', 'Communion (chant 2)', 'Action de grâce', 'Envoi',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    #[DataProvider('roles')]
    public function test_every_role_creates_a_mass(RoleName $role): void
    {
        $user = $this->actingAsRole($role);

        $response = $this->postJson('/api/masses', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.date', '2026-11-29')
            ->assertJsonPath('data.liturgical_name', '1er dimanche de l\'Avent')
            ->assertJsonPath('data.prayer_cycle', 'B')
            ->assertJsonPath('data.liturgical_season', 'advent')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.notes', null);

        $mass = Mass::findOrFail($response->json('data.id'));
        $this->assertSame('2026-11-29', $mass->date->toDateString());
        $this->assertSame($user->id, $mass->created_by);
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

    // Les éléments de la structure (KAN-107), vides (aucun chant, aucun texte), dans leur ordre, renvoyés avec la messe
    public function test_the_parts_are_created_empty_in_liturgical_order(): void
    {
        $this->actingAsRole(RoleName::Member);

        $response = $this->postJson('/api/masses', $this->payload())->assertCreated();

        $this->assertSame(self::PARTS, array_column($response->json('data.parts'), 'label'));
        $this->assertSame(range(1, 21), array_column($response->json('data.parts'), 'position'));

        $parts = MassPart::where('mass_id', $response->json('data.id'))->get();
        $this->assertCount(21, $parts);
        $this->assertCount(21, $parts->pluck('uuid')->filter()->unique());
        $this->assertSame([], $parts->pluck('text')->filter()->all());
        $this->assertDatabaseCount('mass_songs', 0);
    }

    // Chaque messe a ses propres parties ; deux messes le même jour sont permises (veillée et messe du jour, par exemple)
    public function test_several_masses_can_share_a_date(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->postJson('/api/masses', $this->payload())->assertCreated();
        $this->postJson('/api/masses', [...$this->payload(), 'liturgical_name' => 'Messe du soir',])->assertCreated();

        $this->assertDatabaseCount('masses', 2);
        $this->assertDatabaseCount('mass_parts', 42);
    }

    // Le cycle est saisi (le front le propose d'après la date) : il n'est pas recalculé, même s'il ne suit pas la date
    public function test_the_cycle_is_kept_as_entered(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->postJson('/api/masses', [...$this->payload(), 'prayer_cycle' => 'C',])
            ->assertCreated()
            ->assertJsonPath('data.prayer_cycle', 'C');
    }

    // Les notes et le statut du programme (KAN-110) ne se saisissent pas ici : la messe garde les valeurs par défaut, un
    // programme en brouillon
    public function test_notes_and_status_are_not_entered_here(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->postJson('/api/masses', [...$this->payload(), 'notes' => 'Chorale au complet', 'status' => 'ready',])
            ->assertCreated()
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.status', 'draft');
    }

    // Espaces retirés autour du nom ; 255 caractères au plus
    public function test_the_liturgical_name_is_trimmed_and_may_be_255_characters_long(): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->postJson('/api/masses', [...$this->payload(), 'liturgical_name' => '  Noël  ',])
            ->assertCreated()
            ->assertJsonPath('data.liturgical_name', 'Noël');
        $this->postJson('/api/masses', [...$this->payload(), 'liturgical_name' => str_repeat('é', 255),])
            ->assertCreated();
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_refused(array $fields, string $field, string $message): void
    {
        $this->actingAsRole(RoleName::Member);

        $this->postJson('/api/masses', [...$this->payload(), ...$fields])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertDatabaseCount('masses', 0);
        $this->assertDatabaseCount('mass_parts', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidFields(): array
    {
        return [
            'date absente'               => [['date' => null,], 'date', 'La date est obligatoire.',],
            'date au format jj/mm/aaaa'  => [['date' => '29/11/2026',], 'date', 'La date est invalide.',],
            'date qui n\'existe pas'     => [['date' => '2026-02-30',], 'date', 'La date est invalide.',],
            'date avec une heure'        => [['date' => '2026-11-29 10:00',], 'date', 'La date est invalide.',],
            'date avant 2000'            => [['date' => '1999-12-31',], 'date', 'La date doit être comprise entre 2000 et 2100.',],
            'date après 2100'            => [['date' => '2101-01-01',], 'date', 'La date doit être comprise entre 2000 et 2100.',],
            'nom absent'                 => [['liturgical_name' => null,], 'liturgical_name', 'Le nom liturgique est obligatoire.',],
            'nom fait d\'espaces'        => [['liturgical_name' => '   ',], 'liturgical_name', 'Le nom liturgique est obligatoire.',],
            'nom qui n\'est pas du texte' => [['liturgical_name' => ['Noël',],], 'liturgical_name', 'Le nom liturgique est invalide.',],
            'nom de 256 caractères'      => [['liturgical_name' => str_repeat('a', 256),], 'liturgical_name', 'Le nom liturgique ne doit pas dépasser 255 caractères.',],
            'cycle absent'               => [['prayer_cycle' => null,], 'prayer_cycle', 'Le cycle est obligatoire.',],
            'cycle inconnu'              => [['prayer_cycle' => 'D',], 'prayer_cycle', 'Le cycle doit être A, B ou C.',],
            'cycle en minuscule'         => [['prayer_cycle' => 'b',], 'prayer_cycle', 'Le cycle doit être A, B ou C.',],
            'cycle en nombre'            => [['prayer_cycle' => 1,], 'prayer_cycle', 'Le cycle doit être A, B ou C.',],
        ];
    }

    public function test_an_account_without_role_cannot_create_a_mass(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/masses', $this->payload())->assertForbidden();

        $this->assertDatabaseCount('masses', 0);
    }

    // Le compte doit aussi être validé : un membre en attente est refusé par le middleware `account.active`
    public function test_a_pending_member_cannot_create_a_mass(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);

        $this->postJson('/api/masses', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->assertDatabaseCount('masses', 0);
    }

    public function test_a_guest_cannot_create_a_mass(): void
    {
        $this->postJson('/api/masses', $this->payload())->assertUnauthorized();

        $this->assertDatabaseCount('masses', 0);
    }

    /**
     * @return array<string, string>
     */
    private function payload(): array
    {
        return [
            'date'            => '2026-11-29',
            'liturgical_name' => '1er dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ];
    }

    private function actingAsRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);

        return $user;
    }
}
