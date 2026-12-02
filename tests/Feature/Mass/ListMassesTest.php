<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\CreateMassAction;
use App\DTOs\Mass\MassDTO;
use App\Enums\LiturgicalCycle;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\MassSong;
use App\Models\Song;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// GET /api/masses (KAN-21, US-16) : onglets « À venir » (à partir du jour même, à l'heure de la chorale) et « Passées »,
// 20 messes par page, avec le temps liturgique et l'avancement de chaque messe
class ListMassesTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->member = User::factory()->create();
        $this->member->assignRole(RoleName::Member->value);
        Sanctum::actingAs($this->member);

        // Dimanche 29 novembre 2026, 15 h à Antananarivo (12 h UTC)
        $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00', 'UTC'));
    }

    public function test_upcoming_masses_start_today_and_are_sorted_from_the_nearest(): void
    {
        $this->createMass('2026-12-06', '2e dimanche de l\'Avent');
        $this->createMass('2026-11-22', 'Le Christ, Roi de l\'univers');
        $this->createMass('2026-11-29', '1er dimanche de l\'Avent');
        $this->createMass('2027-01-03', 'Épiphanie');

        $response = $this->getJson('/api/masses?period=upcoming')->assertOk();

        $this->assertSame(['2026-11-29', '2026-12-06', '2027-01-03',], $this->dates($response->json('data')));
    }

    // Sans `period`, la liste donne l'onglet ouvert par défaut, « À venir »
    public function test_upcoming_is_the_default_period(): void
    {
        $this->createMass('2026-11-22');
        $this->createMass('2026-11-29');

        $response = $this->getJson('/api/masses')->assertOk();

        $this->assertSame(['2026-11-29',], $this->dates($response->json('data')));
    }

    public function test_past_masses_are_sorted_from_the_most_recent(): void
    {
        $this->createMass('2026-10-25');
        $this->createMass('2026-11-29');
        $this->createMass('2026-11-22');
        $this->createMass('2026-11-15');

        $response = $this->getJson('/api/masses?period=past')->assertOk();

        $this->assertSame(['2026-11-22', '2026-11-15', '2026-10-25',], $this->dates($response->json('data')));
    }

    // Le jour se lit à l'heure de la chorale (UTC+3) : à 21 h UTC le 29, il est déjà minuit le 30 à Antananarivo
    public function test_the_day_changes_at_midnight_in_the_choir_time_zone(): void
    {
        $this->createMass('2026-11-29');
        $this->createMass('2026-11-30');

        $this->travelTo(CarbonImmutable::parse('2026-11-29 20:59:59', 'UTC'));
        $this->assertSame(['2026-11-29', '2026-11-30',], $this->dates($this->getJson('/api/masses')->json('data')));

        $this->travelTo(CarbonImmutable::parse('2026-11-29 21:00:00', 'UTC'));
        $this->assertSame(['2026-11-30',], $this->dates($this->getJson('/api/masses')->json('data')));
        $this->assertSame(['2026-11-29',], $this->dates($this->getJson('/api/masses?period=past')->json('data')));
    }

    // Deux messes le même jour : dans l'ordre de création à venir, dans l'ordre inverse une fois passées
    public function test_masses_of_the_same_day_keep_a_stable_order(): void
    {
        $vigil = $this->createMass('2026-12-24', 'Veillée de Noël');
        $night = $this->createMass('2026-12-24', 'Messe de la nuit');

        $this->assertSame([$vigil->id, $night->id,], array_column($this->getJson('/api/masses')->json('data'), 'id'));

        $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00', 'UTC'));
        $this->assertSame(
            [$night->id, $vigil->id,],
            array_column($this->getJson('/api/masses?period=past')->json('data'), 'id'),
        );
    }

    // Chaque ligne : date, nom, cycle, temps liturgique (calculé), nombre de parties et de parties qui ont un cantique
    // (« 2 / 7 parties »), sans le détail des parties
    public function test_each_mass_comes_with_its_season_and_its_ready_parts(): void
    {
        $mass = $this->createMass('2026-11-29', '1er dimanche de l\'Avent', LiturgicalCycle::B);
        $parts = $mass->parts()->get();
        $song = Song::create(['title' => 'Venez, divin Messie',]);
        $other = Song::create(['title' => 'Rorate caeli',]);
        // Un cantique sur l'Entrée et un sur l'Offertoire (un seul par partie depuis KAN-7)
        MassSong::create(['mass_part_id' => $parts[0]->id, 'song_id' => $song->id,]);
        MassSong::create(['mass_part_id' => $parts[2]->id, 'song_id' => $other->id,]);

        $this->getJson('/api/masses')
            ->assertOk()
            ->assertJsonPath('data.0.id', $mass->id)
            ->assertJsonPath('data.0.date', '2026-11-29')
            ->assertJsonPath('data.0.liturgical_name', '1er dimanche de l\'Avent')
            ->assertJsonPath('data.0.prayer_cycle', 'B')
            ->assertJsonPath('data.0.liturgical_season', 'advent')
            // Les éléments qui acceptent un chant (KAN-107 : 18 sur les 21 de la structure), et ceux qui en ont un
            ->assertJsonPath('data.0.parts_count', 18)
            ->assertJsonPath('data.0.ready_parts_count', 2)
            ->assertJsonMissingPath('data.0.parts');
    }

    public function test_masses_are_paginated_by_twenty(): void
    {
        foreach (range(1, 25) as $day) {
            $this->createMass(CarbonImmutable::parse('2026-12-01')->addDays($day)->toDateString());
        }

        $this->getJson('/api/masses?period=upcoming')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.last_page', 2);

        $second = $this->getJson('/api/masses?period=upcoming&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.date', '2026-12-22');

        // Les liens de pagination gardent l'onglet
        $this->assertStringContainsString('period=upcoming', $second->json('links.prev'));
    }

    // Le nombre de requêtes ne dépend pas du nombre de messes : les parties sont comptées en sous-requêtes
    public function test_the_list_runs_the_same_queries_whatever_the_number_of_masses(): void
    {
        $this->createMass('2026-12-06');
        // Premier appel hors mesure : les rôles du compte connecté sont lus une fois pour toutes
        $this->getJson('/api/masses')->assertOk();
        $few = $this->countQueries(fn () => $this->getJson('/api/masses')->assertOk());

        foreach (range(1, 10) as $day) {
            $this->createMass(CarbonImmutable::parse('2026-12-06')->addDays($day)->toDateString());
        }
        $many = $this->countQueries(fn () => $this->getJson('/api/masses')->assertOk()->assertJsonCount(11, 'data'));

        $this->assertSame($few, $many);
    }

    public function test_an_unknown_period_is_refused(): void
    {
        $this->getJson('/api/masses?period=soon')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period' => 'La période doit être « upcoming » ou « past ».',]);
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_list(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
        $this->createMass('2026-11-29');

        $this->getJson('/api/masses')->assertOk()->assertJsonCount(1, 'data');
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

    public function test_an_account_without_role_cannot_read_the_list(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/masses')->assertForbidden();
    }

    public function test_a_guest_cannot_read_the_list(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/masses')->assertUnauthorized();
    }

    private function createMass(string $date, string $name = 'Messe', LiturgicalCycle $cycle = LiturgicalCycle::A): Mass
    {
        return app(CreateMassAction::class)(new MassDTO(CarbonImmutable::parse($date), $name, $cycle), $this->member)->mass;
    }

    /**
     * @param  list<array<string, mixed>>  $masses
     * @return list<string>
     */
    private function dates(array $masses): array
    {
        return array_column($masses, 'date');
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
