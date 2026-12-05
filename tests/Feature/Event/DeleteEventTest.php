<?php

namespace Tests\Feature\Event;

use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Models\Place;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Suppression d'un événement (KAN-117) : `DELETE /api/events/{uuid}`, droit « gérer les événements », seulement sans
 * présence, inscription ni paiement ; sinon 422, et il s'annule.
 */
class DeleteEventTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
    }

    public function test_an_event_without_records_is_deleted(): void
    {
        $event = Event::factory()->at('Salle paroissiale')->create();

        $this->deleteJson("/api/events/{$event->uuid}")->assertNoContent();

        $this->assertNull(Event::find($event->id));
        // Le lieu reste dans la liste
        $this->assertSame(1, Place::count());
        $this->getJson("/api/events/{$event->uuid}")->assertNotFound();
    }

    public function test_an_event_with_records_is_not_deleted(): void
    {
        $member = $this->userWithRole(RoleName::Member);
        $checked = Event::factory()->create();
        EventCheck::create(['event_id' => $checked->id, 'user_id' => $member->id, 'date_in' => now(),]);
        $subscribed = Event::factory()->create();
        EventSubscription::create(['user_id' => $member->id, 'event_id' => $subscribed->id, 'subscribed_at' => now(),]);
        $paid = Event::factory()->create();
        EventDuesPayment::create(['event_id' => $paid->id, 'user_id' => $member->id, 'amount' => 10000, 'paid_on' => '2026-12-01',]);

        foreach ([$checked, $subscribed, $paid,] as $event) {
            $this->deleteJson("/api/events/{$event->uuid}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'event' => 'Cet événement a des présences, des inscriptions ou des paiements : annulez-le plutôt.',
                ]);
        }

        $this->assertSame(3, Event::count());
    }

    // Les présences saisies à zéro présent ne bloquent pas la suppression : seules les lignes comptent
    public function test_an_event_recorded_with_nobody_present_can_be_deleted(): void
    {
        $event = Event::factory()->recorded()->create();

        $this->deleteJson("/api/events/{$event->uuid}")->assertNoContent();

        $this->assertSame(0, Event::count());
    }

    public function test_a_member_or_an_account_without_role_cannot_delete_an_event(): void
    {
        $event = Event::factory()->create();

        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->deleteJson("/api/events/{$event->uuid}")->assertForbidden();
        }

        $this->assertSame(1, Event::count());
    }

    // Sous PostgreSQL, la suppression verrouille l'événement avant de chercher ses présences : une saisie ou un pointage
    // simultanés (même verrou) passent avant ou après
    public function test_the_event_is_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $event = Event::factory()->create();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->deleteJson("/api/events/{$event->uuid}")->assertNoContent();

        $lock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "events"') && str_contains($sql, 'for update')));
        $check = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "event_checks"')));
        $this->assertNotNull($lock);
        $this->assertNotNull($check);
        $this->assertLessThan($check, $lock);
    }
}
