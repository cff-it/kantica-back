<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Models\Place;
use App\Models\User;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Fiche d'un événement (KAN-118) : `GET /api/events/{uuid}`, pour tout membre. Type, dates, lieu, responsable, statut,
 * nombre d'inscrits, situation du membre connecté et ce qu'il peut faire (`can`) ; jamais la liste nominative des inscrits
 * ni les cotisations.
 */
class EventDetailTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed(RoleSeeder::class);
    }

    public function test_a_member_reads_the_detail_of_an_event(): void
    {
        $manager = $this->member('Rabe', 'Mialy Hanta', null);
        $place = Place::create(['name' => 'Salle paroissiale', 'address' => 'Faravohitra',]);
        $event = Event::factory()
            ->ofType(EventTypeCode::Concert, 'Concert de Noël')
            ->startingAt('2026-12-20 14:00:00')
            ->withSubscriptions()
            ->create(['date_end' => '2026-12-20 17:00:00', 'place_id' => $place->id, 'manager_id' => $manager->id,]);
        EventSubscription::create(['user_id' => $manager->id, 'event_id' => $event->id, 'subscribed_at' => now(),]);
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson("/api/events/{$event->uuid}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id'                   => $event->id,
                'uuid'                 => $event->uuid,
                'name'                 => 'Concert de Noël',
                'type'                 => [
                    'id'     => EventFactory::typeId(EventTypeCode::Concert),
                    'name'   => 'Concert',
                    'color'  => '#8a5a00',
                    'code'   => 'concert',
                    'hidden' => false,
                ],
                'date_start'           => '2026-12-20T14:00:00+00:00',
                'date_end'             => '2026-12-20T17:00:00+00:00',
                'place'                => [
                    'id'        => $place->id,
                    'name'      => 'Salle paroissiale',
                    'address'   => 'Faravohitra',
                    'latitude'  => null,
                    'longitude' => null,
                ],
                'status'                 => 'upcoming',
                'cancelled_at'           => null,
                'subscriptions_status'   => 'open',
                'me'                     => ['present' => null, 'subscribed' => false, 'subscription' => null, 'dues' => null,],
                'manager'                => [
                    'id'         => $manager->id,
                    'uuid'       => $manager->uuid,
                    'first_name' => 'Mialy Hanta',
                    'last_name'  => 'Rabe',
                ],
                'subscriptions_enabled'  => true,
                'subscriptions_open_at'  => null,
                'subscriptions_close_at' => null,
                'dues_amount'            => null,
                'subscriptions_count'    => 1,
                'guests_count'           => 0,
                'attendances_recorded'   => false,
                'can'                    => [
                    'update'              => false,
                    'cancel'              => false,
                    'delete'              => false,
                    'record_attendances'  => false,
                    'subscribe'           => true,
                    'cancel_subscription' => false,
                    'view_subscriptions'  => false,
                    'track_dues'          => false,
                    'view_history'        => false,
                ],
            ],]);
    }

    public function test_an_event_without_manager_nor_place(): void
    {
        $event = Event::factory()->startingAt('2026-12-10 14:00:00')->create();
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson("/api/events/{$event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.manager', null)
            ->assertJsonPath('data.place', null)
            ->assertJsonPath('data.subscriptions_count', 0);
    }

    // Le bureau a « gérer les événements » et « saisir les présences » (droits de départ)
    public function test_the_bureau_can_manage_an_event_without_records(): void
    {
        $event = Event::factory()->startingAt('2026-12-05 05:00:00')->create();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/events/{$event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.can', [
                'update'              => true,
                'cancel'              => true,
                'delete'              => true,
                'record_attendances'  => true,
                'subscribe'           => false,
                'cancel_subscription' => false,
                'view_subscriptions'  => true,
                'track_dues'          => false,
                'view_history'        => true,
            ]);
    }

    // Une présence, une inscription (même annulée, KAN-119) ou un paiement de cotisation (KAN-120) : l'événement ne se
    // supprime plus, il s'annule
    public function test_an_event_with_records_cannot_be_deleted(): void
    {
        $member = $this->userWithRole(RoleName::Member);
        $checked = Event::factory()->startingAt('2026-11-28 14:00:00')->create();
        EventCheck::create(['event_id' => $checked->id, 'user_id' => $member->id, 'date_in' => $checked->date_start,]);
        $subscribed = Event::factory()->startingAt('2026-12-12 14:00:00')->create();
        EventSubscription::create(['user_id' => $member->id, 'event_id' => $subscribed->id, 'subscribed_at' => now(),]);
        $unsubscribed = Event::factory()->startingAt('2026-12-13 14:00:00')->create();
        EventSubscription::create([
            'user_id'              => $member->id,
            'event_id'             => $unsubscribed->id,
            'subscribed_at'        => now(),
            'cancelled_at'         => now(),
            'cancellation_message' => 'Empêché',
        ]);
        $paid = Event::factory()->startingAt('2026-12-19 14:00:00')->create();
        EventDuesPayment::create(['event_id' => $paid->id, 'user_id' => $member->id, 'amount' => 10000, 'paid_on' => '2026-12-01',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/events/{$unsubscribed->uuid}")->assertJsonPath('data.subscriptions_count', 0);

        foreach ([$checked, $subscribed, $unsubscribed, $paid,] as $event) {
            $this->getJson("/api/events/{$event->uuid}")
                ->assertJsonPath('data.can.update', true)
                ->assertJsonPath('data.can.delete', false);
        }
    }

    // Règle du jour J : les présences se saisissent à partir du jour de l'événement, jamais pour un événement annulé
    public function test_attendances_can_be_recorded_from_the_day_of_the_event_unless_cancelled(): void
    {
        $tonight = Event::factory()->startingAt('2026-12-05 20:59:59')->create();
        $tomorrow = Event::factory()->startingAt('2026-12-05 21:00:00')->create();
        $cancelled = Event::factory()->startingAt('2026-12-04 14:00:00')->cancelled()->create();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/events/{$tonight->uuid}")->assertJsonPath('data.can.record_attendances', true);
        $this->getJson("/api/events/{$tomorrow->uuid}")->assertJsonPath('data.can.record_attendances', false);
        $this->getJson("/api/events/{$cancelled->uuid}")
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.can.record_attendances', false);
    }

    // Les actions suivent les droits, pas le rôle : un membre qui reçoit « gérer les événements » les voit
    public function test_the_actions_follow_the_rights(): void
    {
        $event = Event::factory()->startingAt('2026-12-05 05:00:00')->create();
        $member = $this->userWithRole(RoleName::Member);
        Role::findByName(RoleName::Member->value, 'web')->givePermissionTo(PermissionName::ManageEvents->value);
        Sanctum::actingAs($member);

        $this->getJson("/api/events/{$event->uuid}")->assertJsonPath('data.can', [
            'update'              => true,
            'cancel'              => true,
            'delete'              => true,
            'record_attendances'  => false,
            'subscribe'           => false,
            'cancel_subscription' => false,
            'view_subscriptions'  => true,
            'track_dues'          => false,
            'view_history'        => true,
        ]);
    }

    // Le responsable ne modifie l'événement qu'avec le droit (décision du cadrage du lot 8)
    public function test_the_manager_without_the_right_cannot_change_the_event(): void
    {
        $manager = $this->member('Rabe', 'Mialy', null);
        $event = Event::factory()->startingAt('2026-12-10 14:00:00')->create(['manager_id' => $manager->id,]);
        Sanctum::actingAs($manager);

        $this->getJson("/api/events/{$event->uuid}")
            ->assertJsonPath('data.manager.id', $manager->id)
            ->assertJsonPath('data.can.update', false)
            ->assertJsonPath('data.can.delete', false);
    }

    public function test_the_member_sees_his_own_situation(): void
    {
        $me = $this->userWithRole(RoleName::Member);
        $other = $this->userWithRole(RoleName::Member);
        $present = Event::factory()->startingAt('2026-11-28 14:00:00')->recorded()->create();
        $absent = Event::factory()->startingAt('2026-11-21 14:00:00')->recorded()->create();
        EventCheck::create(['event_id' => $present->id, 'user_id' => $me->id, 'date_in' => $present->date_start,]);
        EventCheck::create(['event_id' => $absent->id, 'user_id' => $other->id, 'date_in' => $absent->date_start,]);
        Sanctum::actingAs($me);

        $this->getJson("/api/events/{$present->uuid}")
            ->assertJsonPath('data.me.present', true)
            ->assertJsonPath('data.attendances_recorded', true)
            ->assertJsonPath('data.status', 'finished');
        $this->getJson("/api/events/{$absent->uuid}")->assertJsonPath('data.me.present', false);
    }

    // Ni liste nominative des inscrits, ni présences des autres, ni cotisations : réservées (KAN-119, KAN-120, KAN-121)
    public function test_the_detail_never_gives_the_names_of_the_subscribers_nor_the_payments(): void
    {
        $event = Event::factory()->startingAt('2026-12-12 14:00:00')->create();
        $subscriber = $this->member('Rakotomalala', 'Fara', null);
        EventSubscription::create(['user_id' => $subscriber->id, 'event_id' => $event->id, 'subscribed_at' => now(),]);
        EventDuesPayment::create(['event_id' => $event->id, 'user_id' => $subscriber->id, 'amount' => 10000, 'paid_on' => '2026-12-01',]);
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $response = $this->getJson("/api/events/{$event->uuid}")->assertOk();

        $this->assertStringNotContainsString('Rakotomalala', $response->getContent());
        $this->assertArrayNotHasKey('subscriptions', $response->json('data'));
        $this->assertArrayNotHasKey('payments', $response->json('data'));
        $this->assertSame(1, $response->json('data.subscriptions_count'));
    }

    public function test_every_role_reads_the_detail(): void
    {
        $event = Event::factory()->create();

        foreach ([RoleName::Member, RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));

            $this->getJson("/api/events/{$event->uuid}")->assertOk();
        }
    }

    public function test_an_account_without_role_a_pending_account_or_a_guest_cannot_read_the_detail(): void
    {
        $event = Event::factory()->create();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/events/{$event->uuid}")->assertForbidden();

        Sanctum::actingAs($this->member('Andria', 'Tiana', null, UserStatus::Pending));
        $this->getJson("/api/events/{$event->uuid}")->assertForbidden()->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/events/{$event->uuid}")->assertUnauthorized();
    }
}
