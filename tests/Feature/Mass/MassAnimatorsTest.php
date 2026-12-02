<?php

namespace Tests\Feature\Mass;

use App\Enums\MassRoleName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Mass;
use App\Models\MassRole;
use App\Models\MassRoleAssignment;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Animateurs d'une messe (KAN-26) : `PUT /api/masses/{mass}/animators` (liste complète, secrétaire et admin) et le champ
 * `animators` de la messe composée. Une animation est une affectation du rôle de messe « Animation » du MCD.
 */
class MassAnimatorsTest extends TestCase
{
    use ComposesMasses, CreatesMembers {
        CreatesMembers::userWithRole insteadof ComposesMasses;
    }
    use RefreshDatabase;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        $this->mass = $this->createMass($this->userWithRole(RoleName::Member));
        Sanctum::actingAs($this->userWithRole(RoleName::Secretary));
    }

    // ── Saisie ──────────────────────────────────────────────────────────────

    public function test_the_secretary_sets_the_animators_and_receives_the_composed_mass(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $feno = $this->member('Andriamanana', 'Feno');

        $this->putJson($this->url(), ['member_ids' => [$tojo->id, $feno->id,],])
            ->assertOk()
            ->assertJsonPath('data.id', $this->mass->id)
            ->assertJsonCount(21, 'data.parts')
            // Triés par nom puis prénom, comme la liste des membres
            ->assertJsonPath('data.animators', [
                ['id' => $feno->id, 'first_name' => 'Feno', 'last_name' => 'Andriamanana',],
                ['id' => $tojo->id, 'first_name' => 'Tojo', 'last_name' => 'Randria',],
            ]);

        $this->assertEqualsCanonicalizing([$tojo->id, $feno->id,], $this->animatorIds());
    }

    public function test_the_list_replaces_the_previous_one(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $feno = $this->member('Andriamanana', 'Feno');
        $mialy = $this->member('Rabe', 'Mialy');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id, $feno->id,],])->assertOk();

        $this->putJson($this->url(), ['member_ids' => [$feno->id, $mialy->id,],])->assertOk();

        $this->assertEqualsCanonicalizing([$feno->id, $mialy->id,], $this->animatorIds());
    }

    public function test_an_empty_list_removes_every_animator(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();

        $this->putJson($this->url(), ['member_ids' => [],])
            ->assertOk()
            ->assertJsonPath('data.animators', []);

        $this->assertSame([], $this->animatorIds());
    }

    public function test_sending_the_same_list_twice_writes_nothing_more(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();
        $firstId = MassRoleAssignment::query()->value('id');

        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();

        $this->assertSame(1, MassRoleAssignment::query()->count());
        $this->assertSame($firstId, MassRoleAssignment::query()->value('id'));
    }

    public function test_the_other_mass_roles_and_the_other_masses_are_not_touched(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $reading = MassRole::create(['name' => '1ère lecture',]);
        $other = $this->createMass($this->userWithRole(RoleName::Member), '2026-12-06');
        MassRoleAssignment::create(['mass_id' => $this->mass->id, 'mass_role_id' => $reading->id, 'user_id' => $tojo->id,]);
        $this->putJson("/api/masses/{$other->uuid}/animators", ['member_ids' => [$tojo->id,],])->assertOk();

        $this->putJson($this->url(), ['member_ids' => [],])->assertOk();

        $this->assertSame(1, MassRoleAssignment::query()->where('mass_role_id', $reading->id)->count());
        $this->assertSame([$tojo->id,], $this->animatorIds($other));
    }

    public function test_a_pending_member_can_animate_but_not_the_original_admin_account(): void
    {
        config(['kantica.super_admin.mail' => 'superadmin@example.com',]);
        $pending = $this->member('Andria', 'Tiana', 'T', UserStatus::Pending);
        $superAdmin = User::factory()->create(['mail' => 'superadmin@example.com',]);

        $this->putJson($this->url(), ['member_ids' => [$pending->id,],])->assertOk();
        $this->putJson($this->url(), ['member_ids' => [$pending->id, $superAdmin->id,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => 'Membre inconnu : '.$superAdmin->id.'.',]);

        $this->assertSame([$pending->id,], $this->animatorIds());
    }

    // Un animateur qui sort de la liste de saisie (ici, devenu le compte administrateur originel) se retire sans erreur,
    // mais ne peut plus être choisi
    public function test_an_animator_who_leaves_the_attendance_list_can_still_be_removed(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $feno = $this->member('Andriamanana', 'Feno');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id, $feno->id,],])->assertOk();
        config(['kantica.super_admin.mail' => $tojo->mail,]);

        $this->putJson($this->url(), ['member_ids' => [$feno->id, $tojo->id,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => 'Membre inconnu : '.$tojo->id.'.',]);
        $this->putJson($this->url(), ['member_ids' => [$feno->id,],])->assertOk();

        $this->assertSame([$feno->id,], $this->animatorIds());
    }

    public function test_an_unknown_member_is_refused_and_nothing_is_written(): void
    {
        $tojo = $this->member('Randria', 'Tojo');

        $this->putJson($this->url(), ['member_ids' => [$tojo->id, 999999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => 'Membre inconnu : 999999.',]);

        $this->assertSame([], $this->animatorIds());
    }

    public function test_invalid_lists_are_refused(): void
    {
        $tojo = $this->member('Randria', 'Tojo');

        $this->putJson($this->url(), [])->assertUnprocessable()->assertJsonValidationErrors(['member_ids',]);
        $this->putJson($this->url(), ['member_ids' => 'tous',])->assertUnprocessable()->assertJsonValidationErrors(['member_ids',]);
        $this->putJson($this->url(), ['member_ids' => [$tojo->id, $tojo->id,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids.0', 'member_ids.1',]);
        $this->putJson($this->url(), ['member_ids' => ['abc',],])->assertUnprocessable()->assertJsonValidationErrors(['member_ids.0',]);
        $this->putJson($this->url(), ['member_ids' => [0,],])->assertUnprocessable()->assertJsonValidationErrors(['member_ids.0',]);
        $this->putJson($this->url(), ['member_ids' => [1_000_000_000_000_000_000,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids.0' => 'Chaque identifiant de membre doit faire 18 chiffres au plus.',]);
        $this->putJson($this->url(), ['member_ids' => range(1, 21),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids' => 'Une messe ne peut pas avoir plus de 20 animateurs.',]);
    }

    public function test_an_unknown_mass_gives_a_404(): void
    {
        $this->putJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/animators', ['member_ids' => [],])->assertNotFound();
        $this->putJson('/api/masses/abc/animators', ['member_ids' => [],])->assertNotFound();
        $this->putJson('/api/masses/99999999999999999999/animators', ['member_ids' => [],])->assertNotFound();
    }

    // Le rôle de messe « Animation » est créé par la migration ; s'il a disparu, la saisie le recrée
    public function test_the_animation_role_exists_and_is_recreated_if_missing(): void
    {
        $this->assertSame(1, MassRole::query()->where('name', MassRoleName::Animation->value)->count());
        MassRole::query()->delete();
        $tojo = $this->member('Randria', 'Tojo');

        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();

        $this->assertSame(1, MassRole::query()->where('name', MassRoleName::Animation->value)->count());
        $this->assertSame([$tojo->id,], $this->animatorIds());
    }

    // Index unique (messe, rôle, membre) : un membre n'anime qu'une fois une même messe, même hors de l'API
    public function test_a_member_cannot_hold_the_same_role_twice_on_a_mass(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $role = MassRole::query()->where('name', MassRoleName::Animation->value)->firstOrFail();
        MassRoleAssignment::create(['mass_id' => $this->mass->id, 'mass_role_id' => $role->id, 'user_id' => $tojo->id,]);

        $this->expectException(UniqueConstraintViolationException::class);

        MassRoleAssignment::create(['mass_id' => $this->mass->id, 'mass_role_id' => $role->id, 'user_id' => $tojo->id,]);
    }

    public function test_the_mass_lock_is_taken_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $tojo = $this->member('Randria', 'Tojo');
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();

        $this->assertNotEmpty(array_filter($queries, fn (string $sql) => str_contains(strtolower($sql), 'for update')));
    }

    // ── Lecture ─────────────────────────────────────────────────────────────

    public function test_every_role_reads_the_animators_with_the_composed_mass(): void
    {
        $tojo = $this->member('Randria', 'Marie Tojo');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson("/api/masses/{$this->mass->uuid}")
            ->assertOk()
            ->assertJsonPath('data.animators', [['id' => $tojo->id, 'first_name' => 'Marie Tojo', 'last_name' => 'Randria',],]);
    }

    public function test_a_mass_without_animator_has_an_empty_list_and_the_list_of_masses_has_none(): void
    {
        $this->getJson("/api/masses/{$this->mass->uuid}")->assertOk()->assertJsonPath('data.animators', []);
        $this->getJson('/api/masses')->assertOk()->assertJsonMissingPath('data.0.animators');
    }

    // Une copie est une autre messe, à une autre date : ses animateurs se choisissent à part
    public function test_a_duplicated_mass_has_no_animator(): void
    {
        $tojo = $this->member('Randria', 'Tojo');
        $this->putJson($this->url(), ['member_ids' => [$tojo->id,],])->assertOk();

        $this->postJson("/api/masses/{$this->mass->uuid}/duplicate", [
            'date'            => '2026-12-06',
            'liturgical_name' => '2e dimanche de l\'Avent',
            'prayer_cycle'    => 'B',
        ])->assertCreated();

        $this->assertSame(1, MassRoleAssignment::query()->count());
    }

    // ── Droits ──────────────────────────────────────────────────────────────

    public function test_the_admin_sets_the_animators(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson($this->url(), ['member_ids' => [],])->assertOk();
    }

    // La route contrôle le rôle avec la classe : le refus passe avant tout 404
    public function test_a_member_or_an_account_without_role_cannot_set_the_animators(): void
    {
        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->putJson($this->url(), ['member_ids' => [],])->assertForbidden();
            $this->putJson('/api/masses/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/animators', ['member_ids' => [],])->assertForbidden();
        }
    }

    public function test_a_pending_secretary_or_a_guest_cannot_set_the_animators(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Secretary->value);
        Sanctum::actingAs($pending);

        $this->putJson($this->url(), ['member_ids' => [],])
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->putJson($this->url(), ['member_ids' => [],])->assertUnauthorized();
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    private function url(): string
    {
        return "/api/masses/{$this->mass->uuid}/animators";
    }

    /**
     * @return list<int>
     */
    private function animatorIds(?Mass $mass = null): array
    {
        return MassRoleAssignment::query()
            ->where('mass_id', ($mass ?? $this->mass)->id)
            ->whereRelation('massRole', 'name', MassRoleName::Animation->value)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->all();
    }
}
