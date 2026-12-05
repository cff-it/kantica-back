<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\ExternalType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Event;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Models\External;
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
 * « Mes cotisations » (KAN-120) : `GET /api/me/dues`, pour le compte connecté seulement. Chaque événement où il doit une
 * cotisation (inscription en cours) ou a payé (inscription ou événement annulés depuis : trop-perçu), du plus récent au plus
 * ancien, avec sa situation et ses paiements non annulés, sans leur commentaire ; `meta` : le reste à payer et le
 * trop-perçu, tous événements confondus.
 */
class MyDuesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $me;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
        $this->me = $this->member('Rakoto', 'Fara', 'S');
        $this->treasurer = $this->member('Rasoanaivo', 'Lalao', 'A', role: RoleName::Bureau);
        Sanctum::actingAs($this->me);
    }

    public function test_the_member_reads_his_dues_on_each_event(): void
    {
        $concert = $this->event('Concert de Noël', '2026-12-20 14:00:00', 10000);
        $this->subscribe($concert, $this->me, guests: 2);
        $cash = $this->pay($concert, $this->me, 10000, '2026-12-01', 'Espèces');
        $this->pay($concert, $this->me, 2000, '2026-12-02', cancelled: true);
        $mobile = $this->pay($concert, $this->me, 5000, '2026-12-03');
        // Payée en entier
        $outing = $this->event('Sortie', '2026-11-20 06:00:00', 5000);
        $this->subscribe($outing, $this->me);
        $this->pay($outing, $this->me, 5000, '2026-11-10');
        // Annulé après le paiement : rien n'est plus dû, le paiement est à rendre
        $fair = $this->event('Kermesse', '2026-12-15 08:00:00', 8000, cancelled: true);
        $this->subscribe($fair, $this->me);
        $this->pay($fair, $this->me, 8000, '2026-12-01');
        // Sans inscription, inscription annulée sans paiement, événement annulé sans paiement, sans cotisation : rien à dire
        $this->event('Gala', '2026-12-27 18:00:00', 7000);
        $picnic = $this->event('Pique-nique', '2026-12-13 10:00:00', 4000, cancelled: true);
        $this->subscribe($picnic, $this->me);
        $vigil = $this->event('Veillée', '2026-12-24 20:00:00', 3000);
        $this->subscribe($vigil, $this->me, cancelled: true);
        $rehearsal = Event::factory()->startingAt('2026-12-08 14:00:00')->withSubscriptions()->create();
        $this->subscribe($rehearsal, $this->me);
        // Les paiements des autres ne comptent pas
        $other = $this->member('Andria', 'Hery', 'T');
        $this->subscribe($concert, $other);
        $this->pay($concert, $other, 10000, '2026-12-01');

        $response = $this->getJson('/api/me/dues')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta', ['remaining' => 15000, 'overpaid' => 8000,]);

        $this->assertSame(['Concert de Noël', 'Kermesse', 'Sortie',], array_column(array_column($response->json('data'), 'event'), 'name'));
        $response
            ->assertJsonPath('data.0.event.uuid', $concert->uuid)
            ->assertJsonPath('data.0.event.status', 'upcoming')
            ->assertJsonPath('data.0.dues_amount', 10000)
            ->assertJsonPath('data.0.due', 30000)
            ->assertJsonPath('data.0.paid', 15000)
            ->assertJsonPath('data.0.remaining', 15000)
            ->assertJsonPath('data.0.overpaid', 0)
            // Paiements non annulés, du plus ancien au plus récent, sans commentaire
            ->assertJsonPath('data.0.payments', [
                ['id' => $cash->id, 'amount' => 10000, 'paid_on' => '2026-12-01',],
                ['id' => $mobile->id, 'amount' => 5000, 'paid_on' => '2026-12-03',],
            ])
            ->assertJsonPath('data.1.event.status', 'cancelled')
            ->assertJsonPath('data.1.due', 0)
            ->assertJsonPath('data.1.overpaid', 8000)
            ->assertJsonPath('data.2.event.status', 'finished')
            ->assertJsonPath('data.2.remaining', 0);
        // La ligne d'un événement, sans la situation de présence de la liste
        $this->assertArrayNotHasKey('me', $response->json('data.0.event'));
    }

    // Un paiement fait avant que la personne n'annule son inscription : le trop-perçu reste affiché
    public function test_a_cancelled_subscription_with_a_payment_stays(): void
    {
        $concert = $this->event('Concert de Noël', '2026-12-20 14:00:00', 10000);
        $this->subscribe($concert, $this->me, cancelled: true);
        $this->pay($concert, $this->me, 4000, '2026-12-01');

        $this->getJson('/api/me/dues')
            ->assertOk()
            ->assertJsonPath('data.0.due', 0)
            ->assertJsonPath('data.0.overpaid', 4000)
            ->assertJsonPath('meta', ['remaining' => 0, 'overpaid' => 4000,]);
    }

    public function test_a_member_without_dues_gets_an_empty_list(): void
    {
        $this->getJson('/api/me/dues')
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['remaining' => 0, 'overpaid' => 0,],]);
    }

    public function test_the_list_reads_a_constant_number_of_queries(): void
    {
        $add = function (string $name, string $date): void {
            $event = $this->event($name, $date, 6000);
            $this->subscribe($event, $this->me, guests: 1);
            $this->pay($event, $this->me, 1000, '2026-11-01');
            $this->pay($event, $this->me, 1000, '2026-11-02', cancelled: true);
        };
        $add('Concert 1', '2026-12-20 14:00:00');
        // Les droits du compte sont lus à la première requête, puis gardés pour lui
        $this->getJson('/api/me/dues')->assertOk();
        $few = $this->countQueries(fn () => $this->getJson('/api/me/dues')->assertJsonCount(1, 'data'));

        $add('Concert 2', '2026-12-21 14:00:00');
        $add('Concert 3', '2026-12-22 14:00:00');

        $this->assertSame($few, $this->countQueries(fn () => $this->getJson('/api/me/dues')->assertJsonCount(3, 'data')));
    }

    public function test_a_guest_or_a_pending_account_is_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me/dues')->assertUnauthorized();

        Sanctum::actingAs($this->member('Ravelo', 'Soa', 'S', UserStatus::Pending));
        $this->getJson('/api/me/dues')->assertForbidden();
    }

    // ── Aides ───────────────────────────────────────────────────────────

    private function event(string $name, string $dateStart, int $duesAmount, bool $cancelled = false): Event
    {
        $factory = Event::factory()->ofType(EventTypeCode::Concert, $name)->startingAt($dateStart)->withSubscriptions();

        return ($cancelled ? $factory->cancelled() : $factory)->create(['dues_amount' => $duesAmount,]);
    }

    private function subscribe(Event $event, User $member, int $guests = 0, bool $cancelled = false): void
    {
        $subscription = EventSubscription::create([
            'event_id'      => $event->id,
            'user_id'       => $member->id,
            'subscribed_at' => now()->subDays(10),
            'cancelled_at'  => $cancelled ? now()->subDay() : null,
        ]);

        for ($guest = 1; $guest <= $guests; $guest++) {
            $external = External::create(['last_name' => "Invité {$guest}", 'type' => ExternalType::Guest,]);
            $subscription->guests()->attach($external->id, ['event_id' => $event->id,]);
        }
    }

    private function pay(
        Event $event,
        User $member,
        int $amount,
        string $paidOn,
        ?string $comment = null,
        bool $cancelled = false,
    ): EventDuesPayment {
        $payment = EventDuesPayment::create([
            'event_id'    => $event->id,
            'user_id'     => $member->id,
            'amount'      => $amount,
            'paid_on'     => $paidOn,
            'comment'     => $comment,
            'recorded_by' => $this->treasurer->id,
        ]);

        if ($cancelled) {
            $payment->forceFill(['cancelled_at' => now(), 'cancelled_by' => $this->treasurer->id,])->save();
        }

        return $payment;
    }

    private function countQueries(callable $call): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $call();

        return $count;
    }
}
