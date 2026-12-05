<?php

namespace Tests\Feature\Event;

use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * « Annuler l'événement » et « Rétablir l'événement » (KAN-117) : `PUT /api/events/{uuid}/cancellation` avec
 * `{cancelled: true|false}`, droit « gérer les événements ». Le statut « Annulé » est posé à la main et réversible ; un
 * événement annulé garde ses présences, mais elles ne se saisissent plus, et il quitte « À saisir » et « À venir ».
 */
class CancelEventTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $bureau;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        $this->bureau = $this->userWithRole(RoleName::Bureau);
        Sanctum::actingAs($this->bureau);
    }

    public function test_the_bureau_cancels_then_restores_an_event(): void
    {
        $event = Event::factory()->startingAt('2026-12-12 14:00:00')->create();

        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => true,])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_at', '2026-12-05T11:00:00+00:00')
            ->assertJsonPath('data.can.record_attendances', false);
        $this->assertSame('2026-12-05 11:00:00', $event->fresh()->cancelled_at->toDateTimeString());

        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => false,])
            ->assertOk()
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.cancelled_at', null);
        $this->assertNull($event->fresh()->cancelled_at);
    }

    // Annulé de nouveau : la date de la première annulation reste
    public function test_cancelling_twice_keeps_the_first_date(): void
    {
        $event = Event::factory()->startingAt('2026-12-12 14:00:00')->cancelled('2026-12-01 08:00:00')->create();

        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => true,])
            ->assertOk()
            ->assertJsonPath('data.cancelled_at', '2026-12-01T08:00:00+00:00');
    }

    // Un événement annulé garde ses présences ; il redevient saisissable une fois rétabli
    public function test_a_cancelled_event_keeps_its_attendances_but_they_cannot_be_recorded(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta');
        $event = Event::factory()->startingAt('2026-12-04 14:00:00')->recorded()->create();
        EventCheck::create(['event_id' => $event->id, 'user_id' => $hanta->id, 'date_in' => $event->date_start,]);

        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => true,])->assertOk();

        $this->assertSame(1, EventCheck::where('event_id', $event->id)->count());
        $this->getJson("/api/events/{$event->uuid}/attendances")->assertOk()->assertJsonPath('data.present_count', 1);
        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event' => 'Cet événement est annulé : ses présences ne se saisissent pas.',]);
        $this->assertSame(1, EventCheck::where('event_id', $event->id)->count());

        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => false,])->assertOk();
        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [],])->assertOk();
        $this->assertSame(0, EventCheck::where('event_id', $event->id)->count());
    }

    // Un événement annulé quitte « À saisir » et « À venir » de l'écran « Présences » ; déjà saisi, il reste dans « Déjà
    // saisis »
    public function test_a_cancelled_event_leaves_the_groups_to_record_and_upcoming(): void
    {
        $toRecord = Event::factory()->startingAt('2026-12-04 14:00:00')->create(['name' => 'À saisir',]);
        $upcoming = Event::factory()->startingAt('2026-12-12 14:00:00')->create(['name' => 'À venir',]);
        $recorded = Event::factory()->startingAt('2026-11-28 14:00:00')->recorded()->create(['name' => 'Saisi',]);

        foreach ([$toRecord, $upcoming, $recorded,] as $event) {
            $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => true,])->assertOk();
        }

        $this->getJson('/api/events/attendance-overview')
            ->assertOk()
            ->assertJsonPath('data.to_record', [])
            ->assertJsonPath('data.upcoming', [])
            ->assertJsonPath('data.recorded.*.id', [$recorded->id,])
            ->assertJsonPath('meta.counts', ['to_record' => 0, 'upcoming' => 0, 'recorded' => 1,]);
    }

    public function test_an_invalid_value_is_refused(): void
    {
        $event = Event::factory()->create();

        $this->putJson("/api/events/{$event->uuid}/cancellation", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancelled' => 'Dites si l\'événement est annulé ou non.',]);
        $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => 'oui',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancelled' => 'L\'annulation doit valoir vrai ou faux.',]);
        $this->assertNull($event->fresh()->cancelled_at);
    }

    public function test_a_member_or_an_account_without_role_cannot_cancel_an_event(): void
    {
        $event = Event::factory()->create();

        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->putJson("/api/events/{$event->uuid}/cancellation", ['cancelled' => true,])->assertForbidden();
        }

        $this->assertNull($event->fresh()->cancelled_at);
    }
}
