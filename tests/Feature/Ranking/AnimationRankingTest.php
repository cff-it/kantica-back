<?php

namespace Tests\Feature\Ranking;

use App\Enums\MassRoleName;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\MassRole;
use App\Models\MassRoleAssignment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Top 3 de l'animation (KAN-26, US-14) : `GET /api/rankings/animation`. Une animation est une affectation du rôle de messe
 * « Animation » ; la messe compte à partir de son jour, à l'heure de la chorale.
 *
 * Horloge figée au 28 novembre 2026 à 22 h UTC, soit le 29 novembre à 1 h à Antananarivo (UTC+3) : le jour de la chorale
 * est déjà le 29, alors qu'il est encore le 28 en UTC.
 */
class AnimationRankingTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private MassRole $animation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 22:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        $this->animation = MassRole::query()->where('name', MassRoleName::Animation->value)->firstOrFail();
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
    }

    public function test_the_three_members_who_animated_the_most_masses_are_ranked(): void
    {
        $masses = $this->masses(5);
        $members = [];

        foreach (range(1, 5) as $count) {
            $members[$count] = $this->member("Nom{$count}", "Prénom{$count}");
            $this->animate($members[$count], ...array_slice($masses, 0, $count));
        }

        $response = $this->getJson('/api/rankings/animation')->assertOk();

        $this->assertSame([1, 2, 3,], $response->json('data.*.rank'));
        $this->assertSame([5, 4, 3,], $response->json('data.*.total'));
        $this->assertSame(
            [$members[5]->id, $members[4]->id, $members[3]->id,],
            $response->json('data.*.id'),
        );
        $response->assertJsonPath('meta', ['since' => '2023-01-01', 'limit' => 3,]);
    }

    public function test_each_line_has_the_format_of_the_attendance_ranking(): void
    {
        $member = $this->member('Rakotomalala', 'Jean-Yves');
        $this->animate($member, ...$this->masses(2));

        $this->getJson('/api/rankings/animation')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'rank'       => 1,
                        'id'         => $member->id,
                        'first_name' => 'Jean-Yves',
                        'last_name'  => 'Rakotomalala',
                        'initials'   => 'JR',
                        'total'      => 2,
                    ],
                ],
                'meta' => ['since' => '2023-01-01', 'limit' => 3,],
            ]);
    }

    public function test_only_the_animation_role_counts(): void
    {
        $member = $this->member('Rabe', 'Mialy');
        $reading = MassRole::create(['name' => '1ère lecture',]);
        [$first, $second] = $this->masses(2);
        $this->animate($member, $first);
        MassRoleAssignment::create(['mass_id' => $second->id, 'mass_role_id' => $reading->id, 'user_id' => $member->id,]);

        $this->getJson('/api/rankings/animation')->assertOk()->assertJsonPath('data.0.total', 1);
    }

    public function test_an_empty_ranking_has_no_line(): void
    {
        $this->member('Rabe', 'Mialy');

        $this->getJson('/api/rankings/animation')
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['since' => '2023-01-01', 'limit' => 3,],]);
    }

    // Même départage que le Top 7 : ordre alphabétique du nom puis du prénom, sans casse ni accents
    public function test_a_tie_on_the_third_place_keeps_the_first_in_alphabetical_order(): void
    {
        $masses = $this->masses(3);
        $this->animate($this->member('Haut', 'Un'), ...$masses);
        $this->animate($this->member('Haut', 'Deux'), ...$masses);
        $zafy = $this->member('Zafy', 'Hery');
        $elysee = $this->member('Élysée', 'Noël');
        $this->animate($zafy, $masses[0]);
        $this->animate($elysee, $masses[0]);

        $response = $this->getJson('/api/rankings/animation')->assertOk();

        $this->assertCount(3, $response->json('data'));
        $this->assertSame($elysee->id, $response->json('data.2.id'));
    }

    // Le jour d'une messe se lit à l'heure de la chorale : le 29 novembre est déjà « aujourd'hui » à Antananarivo
    public function test_the_period_goes_from_january_first_2023_to_the_current_day_of_the_choir(): void
    {
        $member = $this->member('Rabe', 'Mialy');
        $this->animate(
            $member,
            $this->mass('2022-12-31'),
            $this->mass('2023-01-01'),
            $this->mass('2026-11-29'),
            $this->mass('2026-11-30'),
        );

        $this->getJson('/api/rankings/animation')->assertOk()->assertJsonPath('data.0.total', 2);
    }

    public function test_the_original_admin_account_is_not_ranked(): void
    {
        config(['kantica.super_admin.mail' => 'superadmin@example.com',]);
        $superAdmin = User::factory()->create(['mail' => 'superadmin@example.com',]);
        $this->animate($superAdmin, ...$this->masses(2));

        $this->getJson('/api/rankings/animation')->assertOk()->assertJsonPath('data', []);
    }

    public function test_the_ranking_follows_the_animators_chosen_on_the_composition(): void
    {
        $mass = $this->mass('2026-11-22');
        $mialy = $this->member('Rabe', 'Mialy');
        Sanctum::actingAs($this->userWithRole(RoleName::Secretary));

        $this->putJson("/api/masses/{$mass->uuid}/animators", ['member_ids' => [$mialy->id,],])->assertOk();

        $this->getJson('/api/rankings/animation')->assertOk()->assertJsonPath('data.0.id', $mialy->id);
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_members(): void
    {
        $masses = $this->masses(3);
        $this->rankingQueryCount();

        foreach (range(1, 3) as $index) {
            $this->animate($this->member("Nom{$index}", 'Membre'), ...$masses);
        }

        $few = $this->rankingQueryCount();

        foreach (range(4, 12) as $index) {
            $this->animate($this->member("Nom{$index}", 'Membre Bis'), ...array_slice($masses, 0, $index % 3 + 1));
        }

        $many = $this->rankingQueryCount();

        $this->assertSame($few, $many);
        $this->assertLessThanOrEqual(3, $many);
    }

    // ── Droits ──────────────────────────────────────────────────────────────

    public function test_the_three_roles_read_the_ranking_but_not_an_account_without_role_nor_a_guest(): void
    {
        foreach ([RoleName::Member, RoleName::Secretary, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));
            $this->getJson('/api/rankings/animation')->assertOk();
        }

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/rankings/animation')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/rankings/animation')->assertUnauthorized();
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    /**
     * Messes passées, une par dimanche en remontant depuis le 22 novembre 2026.
     *
     * @return list<Mass>
     */
    private function masses(int $count): array
    {
        return array_map(
            fn (int $index) => $this->mass(Carbon::parse('2026-11-22')->subWeeks($index)->toDateString()),
            range(0, $count - 1),
        );
    }

    private function mass(string $date): Mass
    {
        return Mass::create(['date' => $date, 'liturgical_name' => 'Dimanche du '.$date,]);
    }

    private function animate(User $member, Mass ...$masses): void
    {
        foreach ($masses as $mass) {
            MassRoleAssignment::create([
                'mass_id'      => $mass->id,
                'mass_role_id' => $this->animation->id,
                'user_id'      => $member->id,
            ]);
        }
    }

    private function rankingQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/rankings/animation')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
