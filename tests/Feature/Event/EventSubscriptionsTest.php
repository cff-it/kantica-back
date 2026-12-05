<?php

namespace Tests\Feature\Event;

use App\Enums\ExternalType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Mail\SubscriptionCancelledMail;
use App\Models\Event;
use App\Models\EventSubscription;
use App\Models\External;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Inscriptions aux événements (KAN-119) : chaque membre s'inscrit lui-même (`PUT /api/events/{uuid}/subscription`), avec un
 * motif, un message et des invités choisis parmi les externes, tant que les inscriptions sont ouvertes ; il annule avec un
 * message (`PUT …/subscription/cancellation`), transmis au responsable par courriel ; le responsable et le droit « gérer
 * les événements » lisent la liste nominative (`GET …/subscriptions`).
 */
class EventSubscriptionsTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
        $this->me = $this->member('Rakoto', 'Fara', 'S');
        Sanctum::actingAs($this->me);
    }

    // ── S'inscrire ──────────────────────────────────────────────────────

    public function test_a_member_subscribes_with_a_reason_a_message_and_guests(): void
    {
        $event = $this->openEvent();
        $sister = $this->external('Rakoto', 'Volana', ExternalType::Family);
        $friend = $this->external('Andria', 'Hery', ExternalType::Guest);

        $this->subscribe($event, [
            'reason'    => 'invitation',
            'message'   => 'Je viens avec ma sœur et un ami.',
            'guest_ids' => [$sister->id, $friend->id,],
        ])
            ->assertOk()
            ->assertJsonPath('data.me.subscribed', true)
            ->assertJsonPath('data.me.subscription', [
                'id'                   => EventSubscription::sole()->id,
                'reason'               => 'invitation',
                'message'              => 'Je viens avec ma sœur et un ami.',
                // Par nom puis prénom
                'guests'               => [
                    ['id' => $friend->id, 'last_name' => 'Andria', 'first_name' => 'Hery', 'type' => 'guest',],
                    ['id' => $sister->id, 'last_name' => 'Rakoto', 'first_name' => 'Volana', 'type' => 'family',],
                ],
                'subscribed_at'        => '2026-12-05T11:00:00+00:00',
                'cancelled_at'         => null,
                'cancellation_message' => null,
            ])
            ->assertJsonPath('data.subscriptions_count', 1)
            ->assertJsonPath('data.guests_count', 2)
            ->assertJsonPath('data.can.subscribe', true)
            ->assertJsonPath('data.can.cancel_subscription', true);

        $this->assertSame(2, DB::table('event_subscription_guests')->where('event_id', $event->id)->count());
    }

    public function test_a_member_subscribes_without_reason_message_nor_guest(): void
    {
        $event = $this->openEvent();

        $this->subscribe($event)
            ->assertOk()
            ->assertJsonPath('data.me.subscription.reason', null)
            ->assertJsonPath('data.me.subscription.message', null)
            ->assertJsonPath('data.me.subscription.guests', []);
        $this->subscribe($event, ['reason' => 'possible_absence', 'message' => '', 'guest_ids' => null,])
            ->assertOk()
            ->assertJsonPath('data.me.subscription.reason', 'possible_absence')
            ->assertJsonPath('data.me.subscription.message', null);
        $this->assertSame(1, EventSubscription::count());
    }

    // « Modifier mon inscription » : motif, message et invités remplacés ; la date d'inscription reste
    public function test_a_member_modifies_his_subscription(): void
    {
        $event = $this->openEvent();
        $sister = $this->external('Rakoto', 'Volana', ExternalType::Family);
        $friend = $this->external('Andria', 'Hery', ExternalType::Guest);
        $this->subscribe($event, ['reason' => 'invitation', 'message' => 'Avec ma sœur', 'guest_ids' => [$sister->id,],]);
        $this->travel(2)->hours();

        $this->subscribe($event, ['reason' => 'other', 'message' => 'Avec un ami', 'guest_ids' => [$friend->id,],])
            ->assertOk()
            ->assertJsonPath('data.me.subscription.reason', 'other')
            ->assertJsonPath('data.me.subscription.message', 'Avec un ami')
            ->assertJsonPath('data.me.subscription.guests.0.id', $friend->id)
            ->assertJsonCount(1, 'data.me.subscription.guests')
            ->assertJsonPath('data.me.subscription.subscribed_at', '2026-12-05T11:00:00+00:00');
        $this->subscribe($event, ['guest_ids' => [],])->assertOk()->assertJsonPath('data.me.subscription.guests', []);
        $this->assertSame(0, DB::table('event_subscription_guests')->count());
    }

    /**
     * Fenêtre des inscriptions : l'événement en accepte, l'ouverture est passée, la clôture (le début de l'événement sans
     * elle) ne l'est pas, et l'événement n'est pas annulé.
     *
     * @return array<string, array{array<string, mixed>, string|null}>
     */
    public static function windows(): array
    {
        return [
            'sans inscriptions'                => [['subscriptions_enabled' => false,], 'Cet événement ne prend pas d\'inscriptions.',],
            'ouverture demain'                 => [['subscriptions_open_at' => '2026-12-06 11:00:00',], 'Les inscriptions à cet événement ne sont pas encore ouvertes.',],
            'ouverture à l\'instant'           => [['subscriptions_open_at' => '2026-12-05 11:00:00',], null,],
            'clôture passée'                   => [['subscriptions_close_at' => '2026-12-05 10:59:59',], 'Les inscriptions à cet événement sont closes.',],
            'clôture à l\'instant'             => [['subscriptions_close_at' => '2026-12-05 11:00:00',], 'Les inscriptions à cet événement sont closes.',],
            'clôture dans une seconde'         => [['subscriptions_close_at' => '2026-12-05 11:00:01',], null,],
            'événement commencé'               => [['date_start' => '2026-12-05 10:00:00',], 'Les inscriptions à cet événement sont closes.',],
            // Début avancé avant la clôture fixée : il l'emporte
            'clôture après un début avancé'    => [['date_start' => '2026-12-05 10:00:00', 'subscriptions_close_at' => '2026-12-06 10:00:00',], 'Les inscriptions à cet événement sont closes.',],
            'événement annulé'                 => [['cancelled_at' => '2026-12-04 10:00:00',], 'Cet événement est annulé : il ne prend plus d\'inscriptions.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('windows')]
    public function test_subscriptions_follow_their_window(array $attributes, ?string $refusal): void
    {
        $event = Event::factory()->startingAt('2026-12-12 14:00:00')->withSubscriptions()->create();
        DB::table('events')->where('id', $event->id)->update($attributes);

        $response = $this->subscribe($event);

        if ($refusal === null) {
            $response->assertOk();
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors(['subscription' => $refusal,]);
            $this->assertSame(0, EventSubscription::count());
        }
    }

    // ── Invités ─────────────────────────────────────────────────────────

    // Un externe n'est invité qu'une fois par événement ; il se libère quand l'inscription qui l'invitait est annulée
    public function test_a_guest_is_invited_once_per_event(): void
    {
        $event = $this->openEvent();
        $other = $this->member('Rasoa', 'Vola', 'A');
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        Sanctum::actingAs($other);
        $this->subscribe($event, ['guest_ids' => [$guest->id,],])->assertOk();

        Sanctum::actingAs($this->me);
        $this->subscribe($event, ['guest_ids' => [$guest->id,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_ids' => 'Hery Andria figure déjà parmi les invités d\'un autre membre.',]);
        $this->assertSame(1, EventSubscription::count());

        // Le même externe peut venir à un autre événement
        $this->subscribe($this->openEvent('2026-12-19 14:00:00'), ['guest_ids' => [$guest->id,],])->assertOk();

        // Gardé par celui qui l'invite quand il modifie son inscription, libéré quand il l'annule
        Sanctum::actingAs($other);
        $this->subscribe($event, ['message' => 'Toujours avec Hery', 'guest_ids' => [$guest->id,],])->assertOk();
        $this->cancel($event, 'Empêché')->assertOk();

        Sanctum::actingAs($this->me);
        $this->subscribe($event, ['guest_ids' => [$guest->id,],])->assertOk()->assertJsonPath('data.guests_count', 1);
    }

    public function test_an_unknown_guest_is_refused(): void
    {
        $event = $this->openEvent();
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);

        $this->subscribe($event, ['guest_ids' => [$guest->id, 999999,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guest_ids' => 'Un invité choisi ne fait plus partie des externes : rechargez la liste.',]);
        $this->assertSame(0, EventSubscription::count());
        $this->assertSame(0, DB::table('event_subscription_guests')->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'motif inconnu'          => [['reason' => 'maladie',], 'reason', 'Le motif doit être Invitation, Absence possible ou Autre.',],
            'message trop long'      => [['message' => str_repeat('a', 1001),], 'message', 'Le message ne doit pas dépasser 1000 caractères.',],
            'message non textuel'    => [['message' => ['a',],], 'message', 'Le message doit être un texte.',],
            'invités en objet'       => [['guest_ids' => ['a' => 1,],], 'guest_ids', 'Les invités doivent être une liste.',],
            'invités en texte'       => [['guest_ids' => 'Hery',], 'guest_ids', 'Les invités doivent être une liste.',],
            'onze invités'           => [['guest_ids' => range(1, 11),], 'guest_ids', 'Pas plus de 10 invités par inscription.',],
            'invité en double'       => [['guest_ids' => [1, 1,],], 'guest_ids.1', 'Un invité est choisi deux fois.',],
            'invité non numérique'   => [['guest_ids' => ['abc',],], 'guest_ids.0', 'Cet invité n\'existe pas : choisissez-le dans la liste des externes.',],
            'invité nul'             => [['guest_ids' => [0,],], 'guest_ids.0', 'Cet invité n\'existe pas : choisissez-le dans la liste des externes.',],
            'invité hors de bigint'  => [['guest_ids' => ['99999999999999999999',],], 'guest_ids.0', 'Cet invité n\'existe pas : choisissez-le dans la liste des externes.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidBodies')]
    public function test_an_invalid_subscription_is_refused(array $body, string $key, string $message): void
    {
        $this->subscribe($this->openEvent(), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message,]);
        $this->assertSame(0, EventSubscription::count());
    }

    // ── Annuler mon inscription ─────────────────────────────────────────

    public function test_cancelling_needs_a_message_and_warns_the_manager(): void
    {
        Mail::fake();
        $manager = $this->member('Rabe', 'Mialy Hanta', 'A');
        $event = $this->openEvent('2026-12-12 14:00:00', ['manager_id' => $manager->id, 'name' => 'Concert de Noël',]);
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        $this->subscribe($event, ['reason' => 'invitation', 'guest_ids' => [$guest->id,],])->assertOk();

        $this->cancel($event, '')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message' => 'Dites au responsable pourquoi vous annulez votre inscription.',]);
        $this->cancel($event, str_repeat('a', 1001))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message' => 'Le message ne doit pas dépasser 1000 caractères.',]);
        Mail::assertNothingQueued();

        $this->travel(1)->hours();
        $this->cancel($event, 'Ma mère est malade, je dois rester auprès d\'elle.')
            ->assertOk()
            ->assertJsonPath('data.me.subscribed', false)
            ->assertJsonPath('data.me.subscription.cancelled_at', '2026-12-05T12:00:00+00:00')
            ->assertJsonPath('data.me.subscription.cancellation_message', 'Ma mère est malade, je dois rester auprès d\'elle.')
            ->assertJsonPath('data.me.subscription.guests', [])
            ->assertJsonPath('data.subscriptions_count', 0)
            ->assertJsonPath('data.guests_count', 0)
            ->assertJsonPath('data.can.cancel_subscription', false)
            ->assertJsonPath('data.can.subscribe', true);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(SubscriptionCancelledMail::class, fn (SubscriptionCancelledMail $mail) => $mail->hasTo($manager->mail)
            && $mail->managerFirstName === 'Mialy'
            && $mail->memberName === 'Fara Rakoto'
            && $mail->eventName === 'Concert de Noël'
            && $mail->eventDate === 'samedi 12 décembre 2026 à 17 h'
            && $mail->cancellationMessage === 'Ma mère est malade, je dois rester auprès d\'elle.'
            && $mail->eventUrl === config('kantica.front_url').'/events/'.$event->uuid);
    }

    // Le courriel, en français : objet, message du membre, lien vers la fiche ; l'heure tombe à la minute près
    public function test_the_mail_to_the_manager(): void
    {
        $mail = new SubscriptionCancelledMail(
            managerFirstName: 'Mialy',
            memberName: 'Fara Rakoto',
            eventName: 'Concert de Noël',
            eventDate: SubscriptionCancelledMail::formatDate(Carbon::parse('2026-12-12 14:30:00', 'UTC')),
            cancellationMessage: 'Ma mère est malade.',
            eventUrl: 'https://kantica.test/events/abc',
        );

        $this->assertSame('samedi 12 décembre 2026 à 17 h 30', $mail->eventDate);
        $mail->assertHasSubject('Annulation d\'une inscription : Concert de Noël');
        $mail->assertSeeInHtml('Bonjour Mialy,');
        $mail->assertSeeInHtml('Fara Rakoto a annulé son inscription à « Concert de Noël », le samedi 12 décembre 2026 à 17 h 30.', false);
        $mail->assertSeeInHtml('Ma mère est malade.');
        $mail->assertSeeInHtml('https://kantica.test/events/abc');
        $mail->assertSeeInHtml('Voir l\'événement', false);
        $mail->assertSeeInText('Vous recevez ce message parce que vous êtes responsable de cet événement.');
        $this->assertInstanceOf(ShouldQueue::class, $mail);
    }

    // Pas de responsable, ou le responsable qui annule sa propre inscription : pas de courriel
    public function test_no_mail_without_manager_nor_to_himself(): void
    {
        Mail::fake();
        $withoutManager = $this->openEvent();
        $mine = $this->openEvent('2026-12-19 14:00:00', ['manager_id' => $this->me->id,]);
        $this->subscribe($withoutManager)->assertOk();
        $this->subscribe($mine)->assertOk();

        $this->cancel($withoutManager, 'Empêché')->assertOk();
        $this->cancel($mine, 'Empêché')->assertOk();

        Mail::assertNothingQueued();
    }

    // L'annulation vaut jusqu'au début de l'événement, même une fois les inscriptions closes
    public function test_cancelling_is_possible_until_the_start(): void
    {
        $event = $this->openEvent('2026-12-12 14:00:00', ['subscriptions_close_at' => '2026-12-06 12:00:00',]);
        $this->subscribe($event)->assertOk();
        $this->travelTo(Carbon::parse('2026-12-10 11:00:00', 'UTC'));

        $this->getJson("/api/events/{$event->uuid}")
            ->assertJsonPath('data.subscriptions_status', 'closed')
            ->assertJsonPath('data.can.subscribe', false)
            ->assertJsonPath('data.can.cancel_subscription', true);
        $this->cancel($event, 'Empêché')->assertOk();
        $this->subscribe($event)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription' => 'Les inscriptions à cet événement sont closes.',]);
    }

    public function test_cancelling_is_refused_without_subscription_after_the_start_or_once_cancelled(): void
    {
        $event = $this->openEvent();

        $this->cancel($event, 'Empêché')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription' => 'Vous n\'avez pas d\'inscription en cours à cet événement.',]);

        $this->subscribe($event)->assertOk();
        $this->cancel($event, 'Empêché')->assertOk();
        $this->cancel($event, 'Toujours empêché')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription' => 'Vous n\'avez pas d\'inscription en cours à cet événement.',]);

        $started = $this->openEvent('2026-12-06 14:00:00');
        $this->subscribe($started)->assertOk();
        $this->travelTo(Carbon::parse('2026-12-06 14:00:00', 'UTC'));
        $this->getJson("/api/events/{$started->uuid}")->assertJsonPath('data.can.cancel_subscription', false);
        $this->cancel($started, 'En retard')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription' => 'L\'événement a commencé : prévenez directement son responsable.',]);

        $cancelled = $this->openEvent('2026-12-19 14:00:00');
        $this->subscribe($cancelled)->assertOk();
        DB::table('events')->where('id', $cancelled->id)->update(['cancelled_at' => now(),]);
        $this->cancel($cancelled, 'Empêché')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subscription' => 'Cet événement est annulé : votre inscription n\'a plus à être annulée.',]);
        $this->assertSame(2, EventSubscription::whereNull('cancelled_at')->count());
    }

    // Une inscription annulée reprend vie tant que les inscriptions sont ouvertes : même ligne, nouvelle date
    public function test_a_cancelled_subscription_can_be_renewed(): void
    {
        $event = $this->openEvent();
        $this->subscribe($event, ['message' => 'Première fois',])->assertOk();
        $this->cancel($event, 'Empêché')->assertOk();
        $this->travel(1)->days();

        $this->subscribe($event, ['message' => 'Finalement disponible',])
            ->assertOk()
            ->assertJsonPath('data.me.subscribed', true)
            ->assertJsonPath('data.me.subscription.subscribed_at', '2026-12-06T11:00:00+00:00')
            ->assertJsonPath('data.me.subscription.cancelled_at', null)
            ->assertJsonPath('data.me.subscription.cancellation_message', null)
            ->assertJsonPath('data.me.subscription.message', 'Finalement disponible');
        $this->assertSame(1, EventSubscription::count());
    }

    // ── Droits ──────────────────────────────────────────────────────────

    // Tout membre s'inscrit (droit de lecture) ; un compte sans rôle ou en attente, ou sans connexion, non
    public function test_who_can_subscribe(): void
    {
        $event = $this->openEvent();

        foreach ([RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));
            $this->subscribe($event)->assertOk();
        }

        Sanctum::actingAs(User::factory()->create());
        $this->subscribe($event)->assertForbidden();
        $this->cancel($event, 'Empêché')->assertForbidden();
        $this->subscribe($this->unknownEvent())->assertForbidden();

        Sanctum::actingAs($this->member('Andria', 'Tiana', null, UserStatus::Pending));
        $this->subscribe($event)->assertForbidden();
        $this->assertSame(2, EventSubscription::count());
    }

    public function test_a_guest_cannot_subscribe(): void
    {
        $event = $this->openEvent();
        $this->app['auth']->forgetGuards();

        $this->putJson("/api/events/{$event->uuid}/subscription", [])->assertUnauthorized();
        $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertUnauthorized();
    }

    public function test_an_unknown_event_is_not_found(): void
    {
        $this->subscribe($this->unknownEvent())->assertNotFound();
        $this->putJson('/api/events/'.$this->unknownEvent()->uuid.'/subscription/cancellation', ['message' => 'Empêché',])
            ->assertNotFound();
        $this->putJson('/api/events/abc/subscription', [])->assertNotFound();
    }

    // ── Liste des inscrits ──────────────────────────────────────────────

    public function test_the_manager_reads_the_list_of_subscribers(): void
    {
        $manager = $this->member('Rabe', 'Mialy', 'A');
        $event = $this->openEvent('2026-12-12 14:00:00', ['manager_id' => $manager->id,]);
        $guest = $this->external('Andria', 'Hery', ExternalType::Musician);
        $tiana = $this->member('Andrianina', 'Tiana Soa', 'T');
        $tiana->update(['nick_name' => 'Titi',]);
        $this->subscribe($event, ['reason' => 'invitation', 'message' => 'Avec Hery', 'guest_ids' => [$guest->id,],]);
        Sanctum::actingAs($tiana);
        $this->subscribe($event);
        $lova = $this->member('Ravelo', 'Lova', 'B');
        Sanctum::actingAs($lova);
        $this->subscribe($event);
        $this->travel(1)->hours();
        $this->cancel($event, 'Empêché');
        $noro = $this->member('Zafy', 'Noro', 'S');
        Sanctum::actingAs($noro);
        $this->subscribe($event);
        $this->travel(1)->hours();
        $this->cancel($event, 'Malade');

        Sanctum::actingAs($manager);
        $response = $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk();

        // En cours par nom puis prénom, puis annulées de la plus récente à la plus ancienne
        $this->assertSame(['Andrianina', 'Rakoto', 'Zafy', 'Ravelo',], array_column(array_column($response->json('data'), 'member'), 'last_name'));
        $response
            ->assertJsonPath('data.0.member', [
                'id'          => $tiana->id,
                'uuid'        => $tiana->uuid,
                'last_name'   => 'Andrianina',
                'first_name'  => 'Tiana Soa',
                'nick_name'   => 'Titi',
                'voice_group' => 'T',
                'voice'       => null,
            ])
            ->assertJsonPath('data.1.reason', 'invitation')
            ->assertJsonPath('data.1.message', 'Avec Hery')
            ->assertJsonPath('data.1.guests', [['id' => $guest->id, 'last_name' => 'Andria', 'first_name' => 'Hery', 'type' => 'musician',],])
            ->assertJsonPath('data.2.cancelled_at', '2026-12-05T13:00:00+00:00')
            ->assertJsonPath('data.2.cancellation_message', 'Malade')
            ->assertJsonPath('data.3.cancellation_message', 'Empêché')
            ->assertJsonPath('meta', ['subscriptions_count' => 2, 'guests_count' => 1, 'cancelled_count' => 2,]);
        // Ni téléphone ni courriel des membres
        $this->assertArrayNotHasKey('phone', $response->json('data.0.member'));
        $this->assertStringNotContainsString('034 12 345 67', $response->getContent());

        // La fiche du responsable lui ouvre la liste, sans lui donner le droit de modifier l'événement
        $this->getJson("/api/events/{$event->uuid}")
            ->assertJsonPath('data.can.view_subscriptions', true)
            ->assertJsonPath('data.can.update', false);
    }

    public function test_the_list_is_for_the_manager_and_the_right_to_manage_events(): void
    {
        $manager = $this->member('Rabe', 'Mialy', 'A');
        $event = $this->openEvent('2026-12-12 14:00:00', ['manager_id' => $manager->id,]);
        $this->subscribe($event)->assertOk();

        // Un autre membre, même inscrit : 403, et la fiche le lui dit
        $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertForbidden();
        $this->getJson("/api/events/{$event->uuid}")->assertJsonPath('data.can.view_subscriptions', false);

        foreach ([RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));
            $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("/api/events/{$event->uuid}")->assertJsonPath('data.can.view_subscriptions', true);
        }

        // Le droit, donné à un membre par son rôle
        $other = $this->member('Rasoa', 'Vola', 'A');
        Role::findByName(RoleName::Member->value, 'web')->givePermissionTo(PermissionName::ManageEvents->value);
        Sanctum::actingAs($other->fresh());
        $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk();

        // Sans rôle : 403 avant tout 404 ; avec un rôle, un événement inconnu donne 404
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertForbidden();
        $this->getJson('/api/events/'.$this->unknownEvent()->uuid.'/subscriptions')->assertForbidden();
        Sanctum::actingAs($manager);
        $this->getJson('/api/events/'.$this->unknownEvent()->uuid.'/subscriptions')->assertNotFound();
    }

    public function test_the_list_reads_a_constant_number_of_queries(): void
    {
        $event = $this->openEvent();
        $bureau = $this->userWithRole(RoleName::Bureau);
        $this->subscribe($event, ['guest_ids' => [$this->external('Andria', 'Hery', ExternalType::Guest)->id,],]);
        Sanctum::actingAs($bureau);
        // Premier appel : les droits du compte sont lus une fois, puis gardés pour cette instance
        $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk();
        $before = $this->countQueries(fn () => $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk());

        foreach (range(1, 5) as $number) {
            Sanctum::actingAs($this->member("Rabe {$number}", 'Lova', 'B'));
            $this->subscribe($event, ['guest_ids' => [$this->external("Andria {$number}", 'Hery', ExternalType::Guest)->id,],]);
        }

        Sanctum::actingAs($bureau);
        $this->assertSame($before, $this->countQueries(fn () => $this->getJson("/api/events/{$event->uuid}/subscriptions")->assertOk()->assertJsonCount(6, 'data')));
    }

    // La fiche ne donne que l'inscription du compte connecté : jamais celle des autres
    public function test_the_detail_gives_only_my_subscription(): void
    {
        $event = $this->openEvent();
        $other = $this->member('Rasoa', 'Vola', 'A');
        Sanctum::actingAs($other);
        $this->subscribe($event, ['message' => 'Message de Vola',])->assertOk();

        Sanctum::actingAs($this->me);
        $response = $this->getJson("/api/events/{$event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.me.subscribed', false)
            ->assertJsonPath('data.me.subscription', null)
            ->assertJsonPath('data.subscriptions_count', 1);
        $this->assertStringNotContainsString('Message de Vola', $response->getContent());
        $this->assertStringNotContainsString('Rasoa', $response->getContent());
    }

    // La liste des événements dit l'état des inscriptions et si le membre est inscrit
    public function test_the_list_of_events_gives_the_state_of_subscriptions(): void
    {
        Event::factory()->startingAt('2026-12-06 14:00:00')->create(['name' => 'Répétition',]);
        Event::factory()->startingAt('2026-12-07 14:00:00')->withSubscriptions('2026-12-06 11:00:00')->create(['name' => 'Prévu',]);
        $open = $this->openEvent('2026-12-08 14:00:00', ['name' => 'Ouvert',]);
        Event::factory()->startingAt('2026-12-09 14:00:00')->withSubscriptions(null, '2026-12-05 10:00:00')->create(['name' => 'Clos',]);
        $this->subscribe($open)->assertOk();

        $rows = collect($this->getJson('/api/events')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame('none', $rows['Répétition']['subscriptions_status']);
        $this->assertSame('planned', $rows['Prévu']['subscriptions_status']);
        $this->assertSame('open', $rows['Ouvert']['subscriptions_status']);
        $this->assertSame('closed', $rows['Clos']['subscriptions_status']);
        $this->assertTrue($rows['Ouvert']['me']['subscribed']);
        $this->assertFalse($rows['Prévu']['me']['subscribed']);

        $this->cancel($open, 'Empêché')->assertOk();
        $this->assertFalse(collect($this->getJson('/api/events')->json('data'))->keyBy('name')['Ouvert']['me']['subscribed']);
    }

    // ── Verrous (PostgreSQL) ────────────────────────────────────────────

    // L'événement est verrouillé avant de relire l'inscription : deux inscriptions simultanées (ou une inscription et la
    // fermeture des inscriptions) passent l'une après l'autre ; les invités sont verrouillés en partage
    public function test_the_event_and_the_guests_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $event = $this->openEvent();
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->subscribe($event, ['guest_ids' => [$guest->id,],])->assertOk();

        $eventLock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "events"') && str_contains($sql, 'for update')));
        $subscriptionLock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "event_subscriptions"') && str_contains($sql, 'for update')));
        $guestLock = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "externals"') && str_contains($sql, 'for share')));
        $this->assertNotNull($eventLock);
        $this->assertNotNull($subscriptionLock);
        $this->assertNotNull($guestLock);
        $this->assertLessThan($subscriptionLock, $eventLock);
    }

    // ── Aides ───────────────────────────────────────────────────────────

    /**
     * Événement à venir dont les inscriptions sont ouvertes (sans dates : jusqu'à son début).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function openEvent(string $dateStart = '2026-12-12 14:00:00', array $attributes = []): Event
    {
        return Event::factory()->startingAt($dateStart)->withSubscriptions()->create($attributes);
    }

    private function unknownEvent(): Event
    {
        return new Event()->forceFill(['uuid' => '0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d',]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function subscribe(Event $event, array $body = []): TestResponse
    {
        return $this->putJson("/api/events/{$event->uuid}/subscription", $body);
    }

    private function cancel(Event $event, string $message): TestResponse
    {
        return $this->putJson("/api/events/{$event->uuid}/subscription/cancellation", ['message' => $message,]);
    }

    private function external(string $lastName, ?string $firstName, ExternalType $type): External
    {
        return External::create(['last_name' => $lastName, 'first_name' => $firstName, 'type' => $type,]);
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
