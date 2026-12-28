<?php

namespace Tests\Feature\User;

use App\Actions\User\CreateCommissionAction;
use App\Actions\User\UpdateCommissionAction;
use App\DTOs\User\CommissionDTO;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Commission;
use App\Models\User;
use App\Repositories\CommissionRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

// Commissions (KAN-114) : écran « Commissions et droits », réservé à l'admin. Nom unique, membres (0, 1 ou plusieurs
// commissions par compte) et droits, chaque liste envoyée complète
class CommissionsTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Par nom sans casse ni accents, chacune avec ses droits (ordre des droits) et ses membres (ordre de la liste des membres)
    public function test_the_admin_lists_the_commissions_with_their_rights_and_members(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $this->getJson('/api/commissions')->assertOk()->assertExactJson(['data' => [],]);

        $vola = $this->member('Rasoa', 'Vola', null);
        $hery = $this->member('Andria', 'Hery Nirina', null);
        $music = Commission::create(['name' => 'Musique',]);
        $music->givePermissionTo([PermissionName::UploadScores->value, PermissionName::ManageSongs->value,]);
        $music->members()->attach([$vola->id, $hery->id,]);
        Commission::create(['name' => 'Écoute',]);
        Commission::create(['name' => 'accueil',]);

        $this->getJson('/api/commissions')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['accueil', 'Écoute', 'Musique',])
            ->assertJsonPath('data.0.rights', [])
            ->assertJsonPath('data.0.members', [])
            ->assertJsonPath('data.2.rights', ['manage_songs', 'upload_scores',])
            ->assertJsonPath('data.2.members', [
                ['id' => $hery->id, 'uuid' => $hery->uuid, 'first_name' => 'Hery Nirina', 'last_name' => 'Andria',],
                ['id' => $vola->id, 'uuid' => $vola->uuid, 'first_name' => 'Vola', 'last_name' => 'Rasoa',],
            ]);
    }

    // Une liste de commissions se lit en un nombre de requêtes qui ne dépend pas de leur nombre
    public function test_the_list_needs_a_constant_number_of_queries(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/commissions')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // Premier appel : cache des permissions de Spatie et rôles du compte, lus une fois
        $count();
        $this->commissionWithMember('Musique');
        $one = $count();
        $this->commissionWithMember('Liturgie');
        $this->commissionWithMember('Accueil');

        $this->assertSame($one, $count());
    }

    public function test_the_admin_adds_a_commission_without_members_or_rights(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $response = $this->postJson('/api/commissions', ['name' => '  Liturgie ',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Liturgie')
            ->assertJsonPath('data.rights', [])
            ->assertJsonPath('data.members', []);

        $this->assertDatabaseHas('commissions', ['id' => $response->json('data.id'), 'name' => 'Liturgie',]);
    }

    // Renommer garde les membres et les droits ; la commission peut corriger la casse de son propre nom
    public function test_the_admin_renames_a_commission_and_keeps_its_members_and_rights(): void
    {
        $commission = $this->commissionWithMember('liturgie');
        $commission->givePermissionTo(PermissionName::EditMasses->value);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$commission->id}", ['name' => 'Liturgie',])
            ->assertOk()
            ->assertJsonPath('data.name', 'Liturgie')
            ->assertJsonPath('data.rights', ['edit_masses',])
            ->assertJsonCount(1, 'data.members');
    }

    // Supprimer une commission : ses membres la quittent, ses droits partent avec elle, les comptes restent
    public function test_deleting_a_commission_removes_its_memberships_and_rights(): void
    {
        $commission = $this->commissionWithMember('Musique');
        $member = $commission->members()->first();
        $commission->givePermissionTo(PermissionName::UploadScores->value);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/commissions/{$commission->id}")->assertNoContent();

        $this->assertDatabaseMissing('commissions', ['id' => $commission->id,]);
        $this->assertDatabaseMissing('commission_user', ['commission_id' => $commission->id,]);
        $this->assertDatabaseMissing('model_has_permissions', ['model_type' => Commission::class, 'model_id' => $commission->id,]);
        $this->assertDatabaseHas('users', ['id' => $member->id,]);
    }

    // « liturgie », « LITURGIE » ou « Lîturgie » sont refusés si « Liturgie » existe, à l'ajout comme au renommage
    public function test_the_name_is_unique_without_case_or_accents(): void
    {
        Commission::create(['name' => 'Liturgie',]);
        $other = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);

        foreach (['liturgie', 'LITURGIE', 'Lîturgie', 'Liturgie',] as $name) {
            $this->postJson('/api/commissions', ['name' => $name,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name' => 'Cette commission existe déjà.',]);
        }

        $this->putJson("/api/commissions/{$other->id}", ['name' => 'liturgie',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette commission existe déjà.',]);
        $this->assertSame(2, Commission::count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidNames(): array
    {
        return [
            'absent'    => [[], 'Le nom de la commission est obligatoire.',],
            'vide'      => [['name' => '   ',], 'Le nom de la commission est obligatoire.',],
            'pas texte' => [['name' => ['Liturgie',],], 'Le nom de la commission doit être un texte.',],
            'trop long' => [['name' => str_repeat('a', 51),], 'Le nom de la commission ne peut pas dépasser 50 caractères.',],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_an_invalid_name_is_refused(array $payload, string $message): void
    {
        $commission = Commission::create(['name' => 'Liturgie',]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/commissions', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => $message,]);
        $this->putJson("/api/commissions/{$commission->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => $message,]);
    }

    // Membres : liste complète, idempotente ; un compte dans plusieurs commissions ; la liste vide les retire tous
    public function test_the_admin_sets_the_members_of_a_commission(): void
    {
        $music = Commission::create(['name' => 'Musique',]);
        $liturgy = Commission::create(['name' => 'Liturgie',]);
        $vola = $this->member('Rasoa', 'Vola', null);
        $hery = $this->member('Andria', 'Hery', null);
        $pending = $this->member('Rakoto', 'Fara', null, UserStatus::Pending);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [$vola->id, $hery->id, $pending->id,],])
            ->assertOk()
            ->assertJsonPath('data.members.*.last_name', ['Andria', 'Rakoto', 'Rasoa',]);
        $this->putJson("/api/commissions/{$liturgy->id}/members", ['member_ids' => [$vola->id,],])->assertOk();

        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [$hery->id,],])
            ->assertOk()
            ->assertJsonPath('data.members.*.id', [$hery->id,]);
        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [$hery->id,],])->assertOk();

        $this->assertEqualsCanonicalizing([$liturgy->id,], $vola->commissions()->pluck('commissions.id')->all());
        $this->assertEqualsCanonicalizing([$music->id,], $hery->commissions()->pluck('commissions.id')->all());

        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [],])
            ->assertOk()
            ->assertJsonPath('data.members', []);
        $this->assertSame(0, $music->members()->count());
    }

    // Seuls les membres de la liste de saisie des présences (actifs et en attente, sans le compte administrateur originel)
    // entrent dans une commission ; rien n'est écrit sinon
    public function test_an_unknown_member_or_the_original_admin_is_refused(): void
    {
        config(['kantica.super_admin.mail' => 'admin@example.com']);
        $original = User::factory()->create(['mail' => 'admin@example.com',]);
        $original->assignRole(RoleName::Admin->value);
        $music = Commission::create(['name' => 'Musique',]);
        $vola = $this->member('Rasoa', 'Vola', null);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [$vola->id, 999_999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => 'Membre inconnu : 999999.',]);
        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [$original->id,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => "Membre inconnu : {$original->id}.",]);

        $this->assertSame(0, $music->members()->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidMemberLists(): array
    {
        return [
            'absente'      => [[], 'member_ids', 'La liste des membres est obligatoire.',],
            'pas tableau'  => [['member_ids' => 'tous',], 'member_ids', 'La liste des membres doit être un tableau.',],
            'pas entier'   => [['member_ids' => ['abc',],], 'member_ids.0', 'Chaque identifiant de membre doit être un nombre entier.',],
            'zéro'         => [['member_ids' => [0,],], 'member_ids.0', 'Chaque identifiant de membre doit être supérieur ou égal à 1.',],
            'trop grand'   => [['member_ids' => [PHP_INT_MAX,],], 'member_ids.0', 'Chaque identifiant de membre doit faire 18 chiffres au plus.',],
            'en double'    => [['member_ids' => [7, 7,],], 'member_ids.0', 'Un membre est choisi deux fois.',],
            'trop de noms' => [['member_ids' => range(1, 1001),], 'member_ids', 'Une commission ne peut pas avoir plus de 1000 membres.',],
        ];
    }

    #[DataProvider('invalidMemberLists')]
    public function test_an_invalid_member_list_is_refused(array $payload, string $field, string $message): void
    {
        $music = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$music->id}/members", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    // Droits : liste complète, rangée dans l'ordre des droits ; la liste vide les retire tous
    public function test_the_admin_sets_the_rights_of_a_commission(): void
    {
        $music = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$music->id}/rights", ['rights' => ['upload_scores', 'manage_songs',],])
            ->assertOk()
            ->assertJsonPath('data.rights', ['manage_songs', 'upload_scores',]);
        $this->putJson("/api/commissions/{$music->id}/rights", ['rights' => ['track_dues',],])
            ->assertOk()
            ->assertJsonPath('data.rights', ['track_dues',]);
        $this->assertSame(['track_dues',], $music->fresh()->permissions->pluck('name')->all());

        $this->putJson("/api/commissions/{$music->id}/rights", ['rights' => [],])
            ->assertOk()
            ->assertJsonPath('data.rights', []);
        $this->assertSame(0, $music->fresh()->permissions->count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidRightLists(): array
    {
        return [
            'absente'     => [[], 'rights', 'La liste des droits est obligatoire.',],
            'pas tableau' => [['rights' => 'tous',], 'rights', 'La liste des droits doit être un tableau.',],
            'inconnu'     => [['rights' => ['manage_rights',],], 'rights.0', 'Ce droit n\'existe pas.',],
            'pas texte'   => [['rights' => [3,],], 'rights.0', 'Chaque droit doit être un texte.',],
            'en double'   => [['rights' => ['track_dues', 'track_dues',],], 'rights.0', 'Un droit est choisi deux fois.',],
            'trop'        => [['rights' => array_fill(0, 10, 'track_dues'),], 'rights', 'Il n\'existe que 9 droits.',],
        ];
    }

    #[DataProvider('invalidRightLists')]
    public function test_an_invalid_right_list_is_refused(array $payload, string $field, string $message): void
    {
        $music = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);

        $this->putJson("/api/commissions/{$music->id}/rights", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function otherRoles(): array
    {
        return [
            'membre' => [RoleName::Member,],
            'bureau' => [RoleName::Bureau,],
        ];
    }

    // Seul l'admin règle les commissions, même avec tous les droits, et le 403 passe avant le 404
    #[DataProvider('otherRoles')]
    public function test_only_the_admin_manages_the_commissions(RoleName $role): void
    {
        $commission = Commission::create(['name' => 'Musique',]);
        $user = $this->userWithRole($role);
        $everything = Commission::create(['name' => 'Tout',]);
        $everything->givePermissionTo(PermissionName::values());
        $everything->members()->attach($user->id);
        Sanctum::actingAs($user);

        $this->getJson('/api/commissions')->assertForbidden();
        $this->postJson('/api/commissions', ['name' => 'Liturgie',])->assertForbidden();
        foreach ([$commission->id, 999,] as $id) {
            $this->putJson("/api/commissions/{$id}", ['name' => 'Liturgie',])->assertForbidden();
            $this->putJson("/api/commissions/{$id}/members", ['member_ids' => [],])->assertForbidden();
            $this->putJson("/api/commissions/{$id}/rights", ['rights' => [],])->assertForbidden();
            $this->deleteJson("/api/commissions/{$id}")->assertForbidden();
        }

        $this->assertSame(['Musique', 'Tout',], Commission::orderBy('name')->pluck('name')->all());
    }

    public function test_an_account_without_role_a_pending_account_and_a_guest_are_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/commissions')->assertForbidden();

        $pending = User::factory()->create(['status' => 'pending',]);
        $pending->assignRole(RoleName::Admin->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/commissions')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/commissions')->assertUnauthorized();
    }

    // Une commission inconnue donne un 404, même avec un corps invalide (lue avant la validation) ; un identifiant non
    // numérique ou de plus de 18 chiffres aussi
    public function test_an_unknown_commission_gives_a_404(): void
    {
        $this->actingAsRole(RoleName::Admin);

        foreach (['999', 'abc', '99999999999999999999',] as $id) {
            $this->putJson("/api/commissions/{$id}", ['name' => '',])->assertNotFound();
            $this->putJson("/api/commissions/{$id}/members", ['member_ids' => 'tous',])->assertNotFound();
            $this->putJson("/api/commissions/{$id}/rights", ['rights' => ['inconnu',],])->assertNotFound();
            $this->deleteJson("/api/commissions/{$id}")->assertNotFound();
        }
    }

    // Filet de l'index unique : un même nom enregistré par une autre requête entre le contrôle et l'écriture donne un 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $commission = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "commissions_name_unique"');
        $this->partialMock(CommissionRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('rename')->andThrow($violation);
        });

        $this->postJson('/api/commissions', ['name' => 'Liturgie',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette commission existe déjà.',]);
        $this->putJson("/api/commissions/{$commission->id}", ['name' => 'Liturgie',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette commission existe déjà.',]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation du nom ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom'  => ['ERROR: duplicate key value violates unique constraint "commissions_name_unique"', true,],
            'SQLite, colonne du nom'    => ['UNIQUE constraint failed: commissions.name', true,],
            'PostgreSQL, autre index'   => ['ERROR: duplicate key value violates unique constraint "commission_user_pkey"', false,],
            'SQLite, autre contrainte'  => ['UNIQUE constraint failed: commission_user.commission_id, commission_user.user_id', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(CommissionRepository::class)->isNameViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $commission = Commission::create(['name' => 'Musique',]);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "commission_user_pkey"');
        $this->partialMock(CommissionRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
            $mock->shouldReceive('rename')->andThrow($violation);
        });

        try {
            app(CreateCommissionAction::class)(new CommissionDTO(id: null, name: 'Liturgie'));
            $this->fail('La violation d\'une autre contrainte aurait dû être relancée.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($violation, $exception);
        }

        $this->expectExceptionObject($violation);
        app(UpdateCommissionAction::class)(new CommissionDTO(id: $commission->id, name: 'Liturgie'));
    }

    // Sous PostgreSQL, chaque changement d'une commission la verrouille d'abord : deux changements passent l'un après l'autre
    public function test_the_commission_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $commission = Commission::create(['name' => 'Musique',]);
        $this->actingAsRole(RoleName::Admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $locked = function () use (&$queries): bool {
            $found = array_filter(
                $queries,
                fn (string $sql) => str_contains($sql, 'from "commissions"') && str_contains($sql, 'for update'),
            );
            $queries = [];

            return $found !== [];
        };

        $this->putJson("/api/commissions/{$commission->id}", ['name' => 'Musique sacrée',])->assertOk();
        $this->assertTrue($locked());
        $this->putJson("/api/commissions/{$commission->id}/members", ['member_ids' => [],])->assertOk();
        $this->assertTrue($locked());
        $this->putJson("/api/commissions/{$commission->id}/rights", ['rights' => ['track_dues',],])->assertOk();
        $this->assertTrue($locked());
        $this->deleteJson("/api/commissions/{$commission->id}")->assertNoContent();
        $this->assertTrue($locked());
    }

    private function actingAsRole(RoleName $role): User
    {
        $user = $this->userWithRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    private function commissionWithMember(string $name): Commission
    {
        $commission = Commission::create(['name' => $name,]);
        $commission->members()->attach($this->member('Rasoa', $name, null)->id);

        return $commission;
    }

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "commissions" ("name") values (?)', [], new Exception($message));
    }
}
