<?php

namespace Tests\Feature\User;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Repositories\UserRepository;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * « Gestion des rôles » (KAN-35, US-25) : liste des comptes et changement de rôle, réservés à l'admin.
 */
class ManageRolesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        // Sans compte administrateur originel, sauf dans les tests qui le définissent
        config(['kantica.super_admin.mail' => null,]);
    }

    // ── Liste ───────────────────────────────────────────────────────────

    public function test_an_admin_lists_the_accounts_with_their_role_and_the_counts_per_role(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $this->member('Rakotoarisoa', 'Lalaina', 'A', role: RoleName::Bureau);
        $this->member('Rabe', 'Mialy', 'S');
        $this->member('Rasoanaivo', 'Hanta', 'A', UserStatus::Pending);
        Sanctum::actingAs($admin);

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.role_counts', ['admin' => 1, 'bureau' => 1, 'membre' => 2,])
            ->assertJsonPath('data.0.last_name', 'Andriamanana')
            ->assertJsonPath('data.0.first_name', 'Feno')
            ->assertJsonPath('data.0.role', 'admin')
            ->assertJsonPath('data.0.mail', $admin->mail)
            ->assertJsonPath('data.1.last_name', 'Rabe')
            ->assertJsonPath('data.1.role', 'membre')
            ->assertJsonPath('data.2.last_name', 'Rakotoarisoa')
            ->assertJsonPath('data.2.role', 'bureau')
            ->assertJsonPath('data.3.status', 'pending')
            ->assertJsonStructure(['data' => [['id', 'mail', 'last_name', 'first_name', 'status', 'role',],],]);
    }

    public function test_the_search_matches_names_and_emails_without_accents_and_keeps_the_counts(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $elysee = $this->member('Élysée', 'Noël', 'S');
        $this->member('Rabe', 'Mialy', 'S');
        $elysee->update(['mail' => 'noel.elysee@exemple.com',]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/users?search=elysee')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $elysee->id)
            ->assertJsonPath('meta.role_counts.membre', 2);

        $this->getJson('/api/users?search=noel.elysee@exemple')->assertJsonPath('data.0.id', $elysee->id);
        $this->getJson('/api/users?search=mialy rabe')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/users?search=inconnu')->assertJsonPath('meta.total', 0);
    }

    public function test_the_list_is_paginated_by_twenty(): void
    {
        $admin = $this->member('Aaa', 'Admin', 'T', role: RoleName::Admin);

        foreach (range(1, 21) as $index) {
            $this->member('Membre'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), 'Test', 'S');
        }

        Sanctum::actingAs($admin);

        $this->getJson('/api/users')->assertJsonCount(20, 'data')->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/users?page=2')->assertJsonCount(2, 'data');
    }

    // Sans borne haute, PHP_INT_MAX passait la validation et le calcul du décalage de la page finissait en erreur 500
    public function test_a_huge_page_is_refused_instead_of_failing(): void
    {
        Sanctum::actingAs($this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin));

        $this->getJson('/api/users?page=100000')->assertOk()->assertJsonCount(0, 'data');

        foreach ([100001, PHP_INT_MAX,] as $page) {
            $this->getJson('/api/users?page='.$page)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['page' => 'La page demandée est trop grande.',]);
        }
    }

    public function test_the_original_admin_account_is_not_listed(): void
    {
        config(['kantica.super_admin.mail' => 'admin@kantica.test',]);
        $original = $this->userWithRole(RoleName::Admin);
        $original->update(['mail' => 'admin@kantica.test',]);
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.role_counts.admin', 1)
            ->assertJsonPath('data.0.id', $admin->id);
    }

    public function test_the_original_admin_account_is_hidden_whatever_the_case_of_its_email(): void
    {
        config(['kantica.super_admin.mail' => 'Admin@Kantica.test',]);
        $original = $this->userWithRole(RoleName::Admin);
        $original->update(['mail' => 'admin@kantica.test',]);
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.role_counts.admin', 1);

        // Protégé de la même façon au changement de rôle
        $this->putJson("/api/users/{$original->uuid}/role", ['role' => 'membre',])->assertUnprocessable();
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_accounts(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $this->member('Rabe', 'Mialy', 'S');
        Sanctum::actingAs($admin);

        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/users')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // Premier appel à vide : il charge aussi le cache des permissions
        $count();
        $withTwo = $count();

        foreach (range(1, 15) as $index) {
            $this->member('Membre'.$index, 'Test', 'S', role: $index % 2 ? RoleName::Member : RoleName::Bureau);
        }

        $this->assertSame($withTwo, $count());
    }

    public function test_only_an_admin_can_list_the_accounts(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();

        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        $this->getJson('/api/users')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson('/api/users')->assertForbidden();
    }

    // ── Changement de rôle ──────────────────────────────────────────────

    public function test_an_admin_changes_the_role_of_an_account_which_keeps_a_single_role(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $member = $this->member('Rabe', 'Mialy', 'S');
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'bureau',])
            ->assertOk()
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.first_name', 'Mialy')
            ->assertJsonPath('data.role', 'bureau');

        $this->assertSame(['bureau',], $member->refresh()->getRoleNames()->all());

        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'admin',])->assertJsonPath('data.role', 'admin');
        $this->assertSame(['admin',], $member->refresh()->getRoleNames()->all());
    }

    // Compte d'un membre ajouté sans email par le bureau (correction hors ticket du 5 décembre 2026), avec le compte
    // administrateur originel défini : listé, cherché par son nom, et son rôle change
    public function test_an_account_without_mail_is_listed_and_its_role_can_be_changed(): void
    {
        config(['kantica.super_admin.mail' => 'admin@kantica.test',]);
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $withoutMail = $this->member('Rabe', 'Mialy', null);
        $withoutMail->forceFill(['mail' => null,])->save();
        Sanctum::actingAs($admin);

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.id', $withoutMail->id)
            ->assertJsonPath('data.1.mail', null);

        $this->getJson('/api/users?search=mialy')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $withoutMail->id);

        $this->putJson("/api/users/{$withoutMail->uuid}/role", ['role' => 'bureau',])
            ->assertOk()
            ->assertJsonPath('data.role', 'bureau');

        $this->assertSame(['bureau',], $withoutMail->refresh()->getRoleNames()->all());
    }

    public function test_an_account_with_several_roles_keeps_only_the_chosen_one(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $member = $this->member('Rabe', 'Mialy', 'S');
        $member->assignRole(RoleName::Bureau->value);
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'membre',])->assertJsonPath('data.role', 'membre');

        $this->assertSame(['membre',], $member->refresh()->getRoleNames()->all());
    }

    public function test_the_last_admin_cannot_lose_the_admin_role(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$admin->uuid}/role", ['role' => 'membre',])
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Impossible de retirer le rôle Admin : c\'est le dernier administrateur.');

        $this->assertTrue($admin->refresh()->hasRole(RoleName::Admin->value));
    }

    public function test_an_admin_can_give_up_the_role_when_another_admin_remains(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $other = $this->member('Rakoto', 'Jean', 'B', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$admin->uuid}/role", ['role' => 'bureau',])
            ->assertOk()
            ->assertJsonPath('data.role', 'bureau');

        // L'autre est maintenant le dernier admin
        Sanctum::actingAs($other);
        $this->putJson("/api/users/{$other->uuid}/role", ['role' => 'membre',])->assertUnprocessable();
    }

    public function test_keeping_the_admin_role_on_the_last_admin_is_accepted(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$admin->uuid}/role", ['role' => 'admin',])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_the_original_admin_account_keeps_its_role(): void
    {
        config(['kantica.super_admin.mail' => 'admin@kantica.test',]);
        $original = $this->userWithRole(RoleName::Admin);
        $original->update(['mail' => 'admin@kantica.test',]);
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$original->uuid}/role", ['role' => 'membre',])
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Le compte administrateur originel de la chorale garde son rôle Admin.');

        $this->assertTrue($original->refresh()->hasRole(RoleName::Admin->value));

        // Il compte parmi les admins : l'autre admin peut donc quitter le rôle
        $this->putJson("/api/users/{$admin->uuid}/role", ['role' => 'membre',])->assertOk();
    }

    public function test_the_original_admin_account_counts_as_an_admin_but_not_in_the_displayed_counts(): void
    {
        config(['kantica.super_admin.mail' => 'admin@kantica.test',]);
        $original = $this->userWithRole(RoleName::Admin);
        $original->update(['mail' => 'admin@kantica.test',]);
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        Sanctum::actingAs($admin);

        // L'écran n'affiche que les comptes de la liste : « 1 admin »
        $this->getJson('/api/users')->assertJsonPath('meta.role_counts.admin', 1);

        // Mais le compte technique est un vrai admin : celui de la liste n'est pas le dernier
        $this->putJson("/api/users/{$admin->uuid}/role", ['role' => 'membre',])->assertOk();
        $this->assertTrue($original->refresh()->hasRole(RoleName::Admin->value));
    }

    public function test_the_role_changes_are_locked_before_the_account_is_read(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $member = $this->member('Rabe', 'Mialy', 'S');
        $calls = new \ArrayObject();

        // Dépôt qui note l'ordre des appels : SQLite sérialise déjà les écritures, la suite ne verrait pas la
        // disparition du verrou sans cela
        $this->app->instance(UserRepository::class, new class($calls) extends UserRepository
        {
            public function __construct(private \ArrayObject $calls) {}

            public function lockRoleChanges(): void
            {
                $this->calls->append('lock');
                parent::lockRoleChanges();
            }

            public function findWithRolesById(int $id): User
            {
                $this->calls->append('read');

                return parent::findWithRolesById($id);
            }
        });
        Sanctum::actingAs($admin);
        DB::enableQueryLog();

        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'bureau',])->assertOk();

        $this->assertSame(['lock', 'read', 'read',], $calls->getArrayCopy());

        // Sous PostgreSQL (CI), la requête de verrou est bien un SELECT ... FOR UPDATE sur le rôle Admin
        if (DB::getDriverName() === 'pgsql') {
            $this->assertNotEmpty(collect(DB::getQueryLog())->filter(
                fn (array $query) => str_contains($query['query'], 'for update') && str_contains($query['query'], 'roles'),
            ));
        }
    }

    public function test_the_role_is_validated(): void
    {
        $admin = $this->member('Andriamanana', 'Feno', 'T', role: RoleName::Admin);
        $member = $this->member('Rabe', 'Mialy', 'S');
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$member->uuid}/role", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'Le rôle est obligatoire.');

        foreach (['externe', 'Admin', 'responsable', 'secretaire', ['admin',], 1,] as $role) {
            $this->putJson("/api/users/{$member->uuid}/role", ['role' => $role,])
                ->assertUnprocessable()
                ->assertJsonPath('errors.role.0', 'Le rôle doit être admin, bureau ou membre.');
        }

        $this->assertSame(['membre',], $member->refresh()->getRoleNames()->all());
    }

    public function test_only_an_admin_can_change_a_role(): void
    {
        $member = $this->member('Rabe', 'Mialy', 'S');
        $secretary = $this->userWithRole(RoleName::Bureau);

        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'admin',])->assertUnauthorized();

        // Un membre ne peut pas se donner le rôle Admin (faille de l'ancien POST /api/users/{user}/roles)
        Sanctum::actingAs($member);
        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'admin',])->assertForbidden();
        $this->putJson('/api/users/00000000-0000-4000-8000-000000000000/role', ['role' => 'admin',])->assertForbidden();

        Sanctum::actingAs($secretary);
        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'bureau',])->assertForbidden();
        $this->putJson("/api/users/{$secretary->uuid}/role", ['role' => 'admin',])->assertForbidden();

        $this->assertSame(['membre',], $member->refresh()->getRoleNames()->all());
        $this->assertFalse($secretary->refresh()->hasRole(RoleName::Admin->value));
    }

    public function test_the_former_route_that_added_roles_no_longer_exists(): void
    {
        $member = $this->member('Rabe', 'Mialy', 'S');
        Sanctum::actingAs($member);

        $this->postJson("/api/users/{$member->uuid}/roles", ['role' => 'admin',])->assertNotFound();

        $this->assertFalse($member->refresh()->hasRole(RoleName::Admin->value));
    }

    public function test_an_unknown_account_returns_404_for_an_admin(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson('/api/users/00000000-0000-4000-8000-000000000000/role', ['role' => 'membre',])->assertNotFound();
        $this->putJson('/api/users/abc/role', ['role' => 'membre',])->assertNotFound();
    }

    public function test_a_pending_admin_cannot_manage_roles(): void
    {
        $member = $this->member('Rabe', 'Mialy', 'S');
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Admin->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/users')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'admin',])->assertForbidden();
    }

    // ── Fiche membre ────────────────────────────────────────────────────

    public function test_the_member_record_shows_the_role_to_the_secretary_and_the_admin(): void
    {
        $member = $this->member('Rabe', 'Mialy', 'S', role: RoleName::Bureau);

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson("/api/members/{$member->uuid}")->assertOk()->assertJsonPath('data.roles', ['bureau',]);

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson("/api/members/{$member->uuid}")->assertOk()->assertJsonPath('data.roles', ['bureau',]);
    }

    // ── Autres routes /api/users ────────────────────────────────────────

    public function test_the_other_user_routes_are_reserved_to_the_admin(): void
    {
        $member = $this->member('Rabe', 'Mialy', 'S');
        $payload = [
            'mail'                  => 'nouveau@exemple.com',
            'last_name'             => 'Nouveau',
            'password'              => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ];

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson("/api/users/{$member->uuid}")->assertForbidden();
        $this->postJson('/api/users', $payload)->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson("/api/users/{$member->uuid}")->assertOk()->assertJsonPath('data.id', $member->id);
        $this->getJson('/api/users/00000000-0000-4000-8000-000000000000')->assertNotFound();
    }
}
