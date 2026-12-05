<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\User;
use App\Repositories\EventRepository;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

// Adresses des événements (KAN-117) : un événement est désigné par son UUID dans toutes les routes `/api/events/{event}`,
// comme une messe (KAN-105), plus par son numéro. Le droit est contrôlé avant que l'événement soit cherché : 403 avant 404
class EventAddressTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private const string UNKNOWN_UUID = '0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d';

    // Routes de l'ancien modèle, remplacées dans le lot 8 : les cotisations (KAN-120). Elles ne lisent pas l'événement et ne
    // répondent donc pas 404 pour un UUID inconnu
    private const array REPLACED_ROUTES = [
        'api/events/{event}/payments',
        'api/events/{event}/payments/users',
        'api/events/{event}/payments/record',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_new_event_gets_a_uuid(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $uuid = $this->postJson('/api/events', [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Repetition),
            'name'          => 'Répétition',
            'date_start'    => '2026-12-10 17:00',
        ])->assertCreated()->json('data.uuid');

        $this->assertMatchesRegularExpression(self::UUID, $uuid);
        $this->assertSame($uuid, Event::sole()->uuid);
    }

    // Les routes désignent l'événement par son UUID, en minuscules ou en majuscules ; son numéro ne mène nulle part
    public function test_event_routes_use_the_uuid(): void
    {
        // Un événement passé : ses présences se saisissent (règle du jour J)
        $event = Event::factory()->startingAt(now()->subDay())->create();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/events/{$event->uuid}")->assertOk()->assertJsonPath('data.id', $event->id);
        $this->getJson('/api/events/'.strtoupper($event->uuid))->assertOk()->assertJsonPath('data.id', $event->id);
        $this->getJson("/api/events/{$event->uuid}/attendances")->assertOk();
        $this->getJson("/api/events/{$event->id}")->assertNotFound();
        $this->getJson("/api/events/{$event->id}/attendances")->assertNotFound();
        $this->getJson("/api/events/{$event->uuid}x")->assertNotFound();
        $this->getJson('/api/events/abc')->assertNotFound();
    }

    // UUID bien formé mais inconnu : 404 pour qui a le droit, 403 pour les autres (le droit passe avant)
    public function test_an_unknown_uuid_is_not_found_after_the_right_check(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson('/api/events/'.self::UNKNOWN_UUID)->assertNotFound();
        $this->deleteJson('/api/events/'.self::UNKNOWN_UUID)->assertNotFound();

        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        $this->getJson('/api/events/'.self::UNKNOWN_UUID)->assertNotFound();
        $this->deleteJson('/api/events/'.self::UNKNOWN_UUID)->assertForbidden();
        $this->putJson('/api/events/'.self::UNKNOWN_UUID.'/cancellation', ['cancelled' => true,])->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/events/'.self::UNKNOWN_UUID)->assertForbidden();
    }

    // Toutes les routes qui nomment `{event}`, lues dans le routeur : une route future y entre d'elle-même. Avec un corps
    // valide pour chacune, la traduction de l'UUID donne 0 pour un événement inconnu, et chaque action doit répondre 404 (une
    // action qui ne lirait pas l'événement travaillerait sur 0). Une route qui exigerait d'autres champs répondrait 422 : le
    // message nomme la route, dont il faut alors compléter le corps
    public function test_every_event_route_answers_404_for_an_unknown_uuid(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($admin);
        $body = [
            'event_type_id'      => EventFactory::typeId(EventTypeCode::Repetition),
            'name'               => 'Répétition',
            'date_start'         => '2026-12-10 17:00',
            'cancelled'          => true,
            'present_member_ids' => [],
            'user_id'            => $admin->id,
        ];
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_contains($route->uri(), '{event}'))
            ->reject(fn (RoutingRoute $route) => in_array($route->uri(), self::REPLACED_ROUTES, true));
        $calls = 0;

        foreach ($routes as $route) {
            foreach (array_diff($route->methods(), ['HEAD',]) as $method) {
                $uri = '/'.str_replace('{event}', self::UNKNOWN_UUID, $route->uri());
                $status = $this->json($method, $uri, $body)->status();

                $this->assertSame(404, $status, "{$method} {$uri} répond {$status} au lieu de 404.");
                $calls++;
            }
        }

        // Fiche, modification, annulation, suppression, saisie des présences (lecture et écriture), inscription, pointage, au
        // moins
        $this->assertGreaterThanOrEqual(8, $calls);
    }

    // L'inscription par un tiers (route remplacée par KAN-119) lit l'événement par son UUID : 201, puis 422 pour un doublon ou
    // un identifiant hors de `bigint` (revue de la PR : elle appelait une méthode retirée du Repository, et répondait 500)
    public function test_subscribing_a_member_reads_the_event(): void
    {
        $event = Event::factory()->create();
        $member = $this->userWithRole(RoleName::Member);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson("/api/events/{$event->uuid}/subscribe", ['user_id' => $member->id,])->assertCreated();
        $this->postJson("/api/events/{$event->uuid}/subscribe", ['user_id' => $member->id,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => 'Ce membre est déjà inscrit à cet événement.',]);
        $this->postJson("/api/events/{$event->uuid}/subscribe", ['user_id' => '99999999999999999999',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id',]);
        $this->postJson("/api/events/{$event->uuid}/check-in", ['user_id' => '99999999999999999999',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id',]);
        $this->assertSame(1, $event->subscriptions()->count());
    }

    // La traduction de `{event}` ne cherche jamais une valeur qui n'est pas un UUID : sous PostgreSQL, la comparaison avec
    // la colonne `uuid` finirait en erreur 500
    public function test_a_value_that_is_not_a_uuid_is_never_looked_up(): void
    {
        $event = Event::factory()->create();
        DB::enableQueryLog();

        $this->assertNull(app(EventRepository::class)->idForUuid('42'));
        $this->assertNull(app(EventRepository::class)->idForUuid('pas-un-uuid'));
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($event->id, app(EventRepository::class)->idForUuid(strtoupper($event->uuid)));
        DB::disableQueryLog();
    }

    public function test_the_uuid_is_unique(): void
    {
        $first = Event::factory()->create();
        $second = Event::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('events')->where('id', $second->id)->update(['uuid' => $first->uuid,]);
    }
}
