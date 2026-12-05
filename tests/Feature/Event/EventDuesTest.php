<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\ExternalType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Commission;
use App\Models\Event;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Models\External;
use App\Models\User;
use Carbon\Carbon;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Cotisations d'un événement (KAN-120) : un montant par personne sur l'événement (`dues_amount`, en ariary, saisi dans le
 * formulaire et seulement avec des inscriptions), dû par chaque inscrit pour lui et pour chacun de ses invités ; qui suit
 * les cotisations lit le tableau (`GET /api/events/{uuid}/dues`), enregistre un paiement (`POST …/dues/payments`, jamais
 * au-delà du reste à payer) et annule un paiement erroné (`PUT …/dues/payments/{id}/cancellation`, jamais effacé). La fiche
 * de l'événement donne au membre sa situation (`me.dues`).
 */
class EventDuesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const string ABSENT = '__absent__';

    // Espace fine insécable entre les milliers, espace insécable avant « Ar » (`Ariary::format`)
    private const string THOUSANDS = "\u{202F}";

    private const string BEFORE_UNIT = "\u{00A0}";

    private User $treasurer;

    private Event $concert;

    private User $andria;

    private User $nirina;

    private User $rakoto;

    private User $zafy;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
        // Le bureau suit les cotisations (droits de départ)
        $this->treasurer = $this->member('Rasoanaivo', 'Lalao', 'A', role: RoleName::Bureau);
        Sanctum::actingAs($this->treasurer);
        $this->concert = Event::factory()
            ->ofType(EventTypeCode::Concert, 'Concert de Noël')
            ->startingAt('2026-12-20 14:00:00')
            ->withSubscriptions()
            ->create(['dues_amount' => 10000,]);
        $this->andria = $this->member('Andria', 'Hery', 'T');
        $this->nirina = $this->member('Nirina', 'Malala', 'A');
        $this->rakoto = $this->member('Rakoto', 'Fara', 'S');
        $this->zafy = $this->member('Zafy', 'Lova', 'A');
    }

    // ── Tableau ─────────────────────────────────────────────────────────

    // Chaque inscrit doit le montant pour lui et pour chacun de ses invités ; une inscription annulée ne reste au tableau
    // que si la personne a payé, et ce qu'elle a payé devient un trop-perçu ; un paiement annulé ne compte plus
    public function test_the_table_gives_each_subscriber_his_situation_and_the_totals(): void
    {
        $this->subscription($this->concert, $this->andria);
        $this->subscription($this->concert, $this->nirina);
        $this->subscription($this->concert, $this->rakoto, guests: 2);
        $this->subscription($this->concert, $this->zafy, cancelledAt: '2026-12-04 10:00:00');
        $this->subscription($this->concert, $this->member('Ravelo', 'Soa', 'S'), cancelledAt: '2026-12-03 10:00:00');
        $cash = $this->payment($this->concert, $this->rakoto, 10000, '2026-12-01', 'Espèces');
        $cancelled = $this->payment($this->concert, $this->rakoto, 2000, '2026-12-02', cancelled: true);
        $mobile = $this->payment($this->concert, $this->rakoto, 5000, '2026-12-03');
        $this->payment($this->concert, $this->andria, 10000, '2026-12-04');
        $this->payment($this->concert, $this->zafy, 10000, '2026-12-02');
        // Un non-inscrit et un autre événement ne comptent pas
        $other = Event::factory()->withSubscriptions()->create(['dues_amount' => 3000,]);
        $this->subscription($other, $this->nirina);
        $this->payment($other, $this->nirina, 3000, '2026-12-01');

        $response = $this->dues($this->concert)
            ->assertOk()
            ->assertJsonPath('meta', [
                'dues_amount' => 10000,
                'totals'      => [
                    'due'           => 50000,
                    'paid'          => 35000,
                    'remaining'     => 25000,
                    'overpaid'      => 10000,
                    'owing_count'   => 2,
                    'settled_count' => 1,
                ],
            ]);

        // En cours d'abord, par nom ; puis annulées avec des paiements
        $this->assertSame(['Andria', 'Nirina', 'Rakoto', 'Zafy',], array_column(array_column($response->json('data'), 'member'), 'last_name'));
        $this->assertSame(
            [[10000, 10000, 0, 0,], [10000, 0, 10000, 0,], [30000, 15000, 15000, 0,], [0, 10000, 0, 10000,],],
            array_map(fn (array $row) => [$row['due'], $row['paid'], $row['remaining'], $row['overpaid'],], $response->json('data')),
        );
        $response->assertJsonPath('data.2', [
            'member'       => [
                'id'          => $this->rakoto->id,
                'uuid'        => $this->rakoto->uuid,
                'first_name'  => 'Fara',
                'last_name'   => 'Rakoto',
                'nick_name'   => null,
                'voice_group' => 'S',
                'voice'       => null,
            ],
            'subscription' => ['guests_count' => 2, 'cancelled_at' => null,],
            'due'          => 30000,
            'paid'         => 15000,
            'remaining'    => 15000,
            'overpaid'     => 0,
            // Tous ses paiements, annulés compris, par date
            'payments'     => [
                [
                    'id'           => $cash->id,
                    'amount'       => 10000,
                    'paid_on'      => '2026-12-01',
                    'comment'      => 'Espèces',
                    'recorded_by'  => $this->person($this->treasurer, 'Lalao', 'Rasoanaivo'),
                    'recorded_at'  => '2026-12-05T11:00:00+00:00',
                    'cancelled_at' => null,
                    'cancelled_by' => null,
                ],
                [
                    'id'           => $cancelled->id,
                    'amount'       => 2000,
                    'paid_on'      => '2026-12-02',
                    'comment'      => null,
                    'recorded_by'  => $this->person($this->treasurer, 'Lalao', 'Rasoanaivo'),
                    'recorded_at'  => '2026-12-05T11:00:00+00:00',
                    'cancelled_at' => '2026-12-05T11:00:00+00:00',
                    'cancelled_by' => $this->person($this->treasurer, 'Lalao', 'Rasoanaivo'),
                ],
                [
                    'id'           => $mobile->id,
                    'amount'       => 5000,
                    'paid_on'      => '2026-12-03',
                    'comment'      => null,
                    'recorded_by'  => $this->person($this->treasurer, 'Lalao', 'Rasoanaivo'),
                    'recorded_at'  => '2026-12-05T11:00:00+00:00',
                    'cancelled_at' => null,
                    'cancelled_by' => null,
                ],
            ],
        ]);
        $response->assertJsonPath('data.3.subscription.cancelled_at', '2026-12-04T10:00:00+00:00');
    }

    public function test_an_event_without_subscriber_has_an_empty_table(): void
    {
        $this->dues($this->concert)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.totals.due', 0)
            ->assertJsonPath('meta.totals.owing_count', 0);
    }

    // Le compte qui a saisi un paiement peut disparaître : le paiement reste, sans auteur
    public function test_a_payment_keeps_its_place_when_its_author_is_deleted(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $author = $this->member('Bema', 'Toky', 'B', role: RoleName::Bureau);
        EventDuesPayment::create([
            'event_id'    => $this->concert->id,
            'user_id'     => $this->nirina->id,
            'amount'      => 4000,
            'paid_on'     => '2026-12-01',
            'recorded_by' => $author->id,
        ]);
        $author->delete();

        $this->dues($this->concert)
            ->assertOk()
            ->assertJsonPath('data.0.paid', 4000)
            ->assertJsonPath('data.0.payments.0.recorded_by', null);
    }

    // Mêmes sortes de lignes (invités, paiement annulé, inscription annulée), trois fois plus nombreuses : autant de requêtes
    public function test_the_table_reads_a_constant_number_of_queries(): void
    {
        $add = function (User $member, ?User $cancelled): void {
            $this->subscription($this->concert, $member, guests: 2);
            $this->payment($this->concert, $member, 1000, '2026-12-01', 'Espèces');
            $this->payment($this->concert, $member, 1000, '2026-12-02', cancelled: true);
            $this->subscription($this->concert, $cancelled, cancelledAt: '2026-12-04 10:00:00');
            $this->payment($this->concert, $cancelled, 2000, '2026-12-01');
        };
        $add($this->andria, $this->zafy);
        // Les droits du compte sont lus à la première requête, puis gardés pour lui
        $this->dues($this->concert)->assertOk();
        $few = $this->countQueries(fn () => $this->dues($this->concert)->assertOk()->assertJsonCount(2, 'data'));

        $add($this->nirina, $this->member('Ravelo', 'Soa', 'B'));
        $add($this->rakoto, $this->member('Bema', 'Toky', 'T'));

        $this->assertSame($few, $this->countQueries(fn () => $this->dues($this->concert)->assertOk()->assertJsonCount(6, 'data')));
    }

    // ── Enregistrer un paiement ─────────────────────────────────────────

    public function test_a_payment_is_recorded_and_the_table_returned(): void
    {
        $this->subscription($this->concert, $this->nirina);

        $this->record($this->concert, $this->nirina, 4000, ['comment' => '  Mobile money ',])
            ->assertCreated()
            ->assertJsonPath('data.0.paid', 4000)
            ->assertJsonPath('data.0.remaining', 6000)
            ->assertJsonPath('data.0.payments.0.amount', 4000)
            ->assertJsonPath('data.0.payments.0.paid_on', '2026-12-05')
            ->assertJsonPath('data.0.payments.0.comment', 'Mobile money')
            ->assertJsonPath('data.0.payments.0.recorded_by.id', $this->treasurer->id)
            ->assertJsonPath('meta.totals.paid', 4000);

        $payment = EventDuesPayment::sole();
        $this->assertSame($this->concert->id, $payment->event_id);
        $this->assertSame($this->nirina->id, $payment->user_id);
        $this->assertSame(4000, $payment->amount);
        $this->assertSame('2026-12-05', $payment->paid_on->toDateString());
        $this->assertSame($this->treasurer->id, $payment->recorded_by);
        $this->assertNull($payment->cancelled_at);
    }

    // Plusieurs paiements jusqu'au reste exact, jamais au-delà
    public function test_a_payment_never_exceeds_what_remains_to_pay(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $this->subscription($this->concert, $this->rakoto, guests: 2);
        $this->payment($this->concert, $this->rakoto, 15000, '2026-12-01');

        $this->record($this->concert, $this->nirina, 4000)->assertCreated();
        $this->record($this->concert, $this->nirina, 6001)
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'Le paiement dépasse le reste à payer (6'.self::THOUSANDS.'000'.self::BEFORE_UNIT.'Ar).');
        $this->record($this->concert, $this->nirina, 6000)->assertCreated()->assertJsonPath('data.0.remaining', 0);
        $this->record($this->concert, $this->nirina, 1)
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'Cette personne a déjà tout payé.');
        // Les invités comptent : 30 000 Ar dus, 15 000 payés
        $this->record($this->concert, $this->rakoto, 15001)
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'Le paiement dépasse le reste à payer (15'.self::THOUSANDS.'000'.self::BEFORE_UNIT.'Ar).');
        $this->record($this->concert, $this->rakoto, 15000)->assertCreated();

        $this->assertSame(10000, (int) EventDuesPayment::where('user_id', $this->nirina->id)->sum('amount'));
        $this->assertSame(30000, (int) EventDuesPayment::where('user_id', $this->rakoto->id)->sum('amount'));
    }

    // Un paiement annulé libère son montant
    public function test_a_cancelled_payment_does_not_count_in_the_remaining(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $this->payment($this->concert, $this->nirina, 10000, '2026-12-01', cancelled: true);

        $this->record($this->concert, $this->nirina, 10000)->assertCreated()->assertJsonPath('data.0.remaining', 0);
    }

    // L'inscrit qui retire ses invités après avoir payé pour eux : le trop-perçu apparaît (à lui rendre)
    public function test_a_subscriber_who_removes_his_guests_has_paid_too_much(): void
    {
        $guests = $this->subscription($this->concert, $this->rakoto, guests: 2)->guests()->get();
        $this->payment($this->concert, $this->rakoto, 30000, '2026-12-01');
        $this->assertCount(2, $guests);

        Sanctum::actingAs($this->rakoto);
        $this->putJson("/api/events/{$this->concert->uuid}/subscription", ['guest_ids' => [$guests[0]->id,],])->assertOk();

        Sanctum::actingAs($this->treasurer);
        $this->dues($this->concert)
            ->assertJsonPath('data.0.due', 20000)
            ->assertJsonPath('data.0.remaining', 0)
            ->assertJsonPath('data.0.overpaid', 10000)
            ->assertJsonPath('meta.totals.overpaid', 10000);
        $this->record($this->concert, $this->rakoto, 1)->assertUnprocessable();
    }

    public function test_only_a_current_subscriber_pays(): void
    {
        $this->subscription($this->concert, $this->zafy, cancelledAt: '2026-12-04 10:00:00');

        foreach ([$this->zafy, $this->andria,] as $member) {
            $this->record($this->concert, $member, 1000)
                ->assertUnprocessable()
                ->assertJsonPath('errors.member_id.0', 'Cette personne n\'est pas inscrite à l\'événement.');
        }
        $this->postJson("/api/events/{$this->concert->uuid}/dues/payments", [
            'member_id' => 999999,
            'amount'    => 1000,
            'paid_on'   => '2026-12-05',
        ])->assertUnprocessable()->assertJsonPath('errors.member_id.0', 'Cette personne n\'est pas inscrite à l\'événement.');

        $this->assertSame(0, EventDuesPayment::count());
    }

    public function test_an_event_without_dues_or_cancelled_takes_no_payment(): void
    {
        $free = Event::factory()->withSubscriptions()->create();
        $cancelled = Event::factory()->withSubscriptions()->cancelled()->create(['dues_amount' => 5000,]);
        $this->subscription($free, $this->nirina);
        $this->subscription($cancelled, $this->nirina);

        $this->record($free, $this->nirina, 1000)
            ->assertUnprocessable()
            ->assertJsonPath('errors.dues.0', 'Cet événement ne demande pas de cotisation.');
        $this->record($cancelled, $this->nirina, 1000)
            ->assertUnprocessable()
            ->assertJsonPath('errors.dues.0', 'Cet événement est annulé : il ne prend plus de paiement.');
        $this->assertSame(0, EventDuesPayment::count());
        // Le tableau d'un événement sans cotisation reste lisible : rien n'y est dû
        $this->dues($free)->assertOk()->assertJsonPath('meta.dues_amount', null)->assertJsonPath('data.0.due', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayments')]
    public function test_an_invalid_payment_is_refused(array $overrides, string $key, string $message): void
    {
        $this->subscription($this->concert, $this->nirina);
        $body = array_filter(
            [...['member_id' => $this->nirina->id, 'amount' => 1000, 'paid_on' => '2026-12-05',], ...$overrides,],
            fn (mixed $value) => $value !== self::ABSENT,
        );

        $this->postJson("/api/events/{$this->concert->uuid}/dues/payments", $body)
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$key}.0", $message);
        $this->assertSame(0, EventDuesPayment::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPayments(): array
    {
        $ariary = fn (string $amount) => str_replace(' ', self::THOUSANDS, $amount).self::BEFORE_UNIT.'Ar';

        return [
            'personne absente'        => [['member_id' => self::ABSENT,], 'member_id', 'Choisissez la personne qui paie.',],
            'personne en texte'       => [['member_id' => 'abc',], 'member_id', 'La personne qui paie doit être désignée par l\'identifiant de son compte.',],
            'personne à zéro'         => [['member_id' => 0,], 'member_id', 'Cette personne n\'est pas inscrite à l\'événement.',],
            'identifiant trop grand'  => [['member_id' => 1000000000000000000,], 'member_id', 'Cette personne n\'est pas inscrite à l\'événement.',],
            'montant absent'          => [['amount' => self::ABSENT,], 'amount', 'Le montant du paiement est obligatoire.',],
            'montant nul'             => [['amount' => 0,], 'amount', 'Le montant doit être d\'au moins '.$ariary('1').'.',],
            'montant négatif'         => [['amount' => -500,], 'amount', 'Le montant doit être d\'au moins '.$ariary('1').'.',],
            'montant décimal'         => [['amount' => 1500.5,], 'amount', 'Le montant doit être un nombre entier d\'ariary.',],
            'montant en texte'        => [['amount' => 'mille',], 'amount', 'Le montant doit être un nombre entier d\'ariary.',],
            'montant trop grand'      => [['amount' => 10000001,], 'amount', 'Le montant ne peut pas dépasser '.$ariary('10 000 000').'.',],
            'date absente'            => [['paid_on' => self::ABSENT,], 'paid_on', 'La date du paiement est obligatoire.',],
            'date mal écrite'         => [['paid_on' => '05/12/2026',], 'paid_on', 'La date du paiement n\'est pas valide.',],
            'date impossible'         => [['paid_on' => '2026-02-30',], 'paid_on', 'La date du paiement n\'est pas valide.',],
            'date à venir'            => [['paid_on' => '2026-12-06',], 'paid_on', 'La date du paiement ne peut pas être dans le futur.',],
            'commentaire trop long'   => [['comment' => str_repeat('a', 501),], 'comment', 'Le commentaire ne doit pas dépasser 500 caractères.',],
            'commentaire en liste'    => [['comment' => ['a',],], 'comment', 'Le commentaire doit être un texte.',],
        ];
    }

    // La date du jour est celle de la chorale : à 1 h du matin à Antananarivo (22 h UTC la veille), c'est déjà le lendemain
    public function test_the_payment_date_follows_the_day_of_the_choir(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $this->travelTo(Carbon::parse('2026-12-05 22:00:00', 'UTC'));

        $this->record($this->concert, $this->nirina, 1000, ['paid_on' => '2026-12-06',])->assertCreated();
        $this->record($this->concert, $this->nirina, 1000, ['paid_on' => '2026-12-07',])->assertUnprocessable();
        // Une date ancienne est permise (paiement reçu avant d'être saisi)
        $this->record($this->concert, $this->nirina, 1000, ['paid_on' => '2026-10-01',])->assertCreated();
    }

    // ── Annuler un paiement ─────────────────────────────────────────────

    public function test_a_payment_is_cancelled_never_erased(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $payment = $this->payment($this->concert, $this->nirina, 4000, '2026-12-01');
        $this->travelTo(Carbon::parse('2026-12-05 12:30:00', 'UTC'));

        $this->cancelPayment($this->concert, $payment->id)
            ->assertOk()
            ->assertJsonPath('data.0.paid', 0)
            ->assertJsonPath('data.0.remaining', 10000)
            ->assertJsonPath('data.0.payments.0.cancelled_at', '2026-12-05T12:30:00+00:00')
            ->assertJsonPath('data.0.payments.0.cancelled_by', $this->person($this->treasurer, 'Lalao', 'Rasoanaivo'));

        $payment->refresh();
        $this->assertSame(4000, $payment->amount);
        $this->assertSame('2026-12-05 12:30:00', $payment->cancelled_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->treasurer->id, $payment->cancelled_by);

        // Une seconde annulation ne change rien : la première date et son auteur restent
        $this->travelTo(Carbon::parse('2026-12-05 13:00:00', 'UTC'));
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->cancelPayment($this->concert, $payment->id)->assertOk();
        $payment->refresh();
        $this->assertSame('2026-12-05 12:30:00', $payment->cancelled_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->treasurer->id, $payment->cancelled_by);
    }

    // Corriger une erreur reste permis sur un événement annulé depuis
    public function test_a_payment_of_a_cancelled_event_can_still_be_cancelled(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $payment = $this->payment($this->concert, $this->nirina, 4000, '2026-12-01');
        $this->concert->update(['cancelled_at' => now(),]);

        $this->cancelPayment($this->concert, $payment->id)->assertOk();
        $this->assertNotNull($payment->refresh()->cancelled_at);
    }

    public function test_an_unknown_payment_or_one_of_another_event_is_not_found(): void
    {
        $other = Event::factory()->withSubscriptions()->create(['dues_amount' => 3000,]);
        $this->subscription($other, $this->nirina);
        $foreign = $this->payment($other, $this->nirina, 3000, '2026-12-01');

        $this->cancelPayment($this->concert, $foreign->id)->assertNotFound();
        $this->cancelPayment($this->concert, 999999)->assertNotFound();
        $this->putJson("/api/events/{$this->concert->uuid}/dues/payments/abc/cancellation")->assertNotFound();
        $this->putJson("/api/events/{$this->concert->uuid}/dues/payments/99999999999999999999/cancellation")->assertNotFound();
        $this->assertNull($foreign->refresh()->cancelled_at);
    }

    // ── Droits ──────────────────────────────────────────────────────────

    // Le droit « suivre les cotisations », contrôlé sur la route avec la classe : 403 avant tout 404
    public function test_a_member_without_the_right_is_refused_before_any_lookup(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $payment = $this->payment($this->concert, $this->nirina, 4000, '2026-12-01');
        $unknown = '0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d';
        Sanctum::actingAs($this->nirina);

        foreach ([$this->concert->uuid, $unknown,] as $uuid) {
            $this->getJson("/api/events/{$uuid}/dues")->assertForbidden();
            $this->postJson("/api/events/{$uuid}/dues/payments", [])->assertForbidden();
            $this->putJson("/api/events/{$uuid}/dues/payments/{$payment->id}/cancellation")->assertForbidden();
        }
        $this->assertNull($payment->refresh()->cancelled_at);
    }

    // Le droit vient aussi d'une commission (la trésorerie), et l'admin l'a toujours
    public function test_the_right_comes_from_a_commission_and_the_admin_always_has_it(): void
    {
        $commission = Commission::create(['name' => 'Trésorerie',]);
        $commission->givePermissionTo(PermissionName::TrackDues->value);
        $commission->members()->attach($this->andria->id);

        foreach ([$this->andria, $this->userWithRole(RoleName::Admin),] as $user) {
            Sanctum::actingAs($user);
            $this->dues($this->concert)->assertOk();
        }
    }

    public function test_a_guest_or_a_pending_account_is_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/events/{$this->concert->uuid}/dues")->assertUnauthorized();

        Sanctum::actingAs($this->member('Ravelo', 'Soa', 'S', UserStatus::Pending, RoleName::Bureau));
        $this->getJson("/api/events/{$this->concert->uuid}/dues")->assertForbidden();
    }

    public function test_an_unknown_or_malformed_event_is_not_found(): void
    {
        $this->getJson('/api/events/0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d/dues')->assertNotFound();
        $this->getJson('/api/events/abc/dues')->assertNotFound();
        $this->getJson("/api/events/{$this->concert->id}/dues")->assertNotFound();
    }

    // ── Fiche de l'événement ────────────────────────────────────────────

    // Le membre voit sa propre situation (lui et ses invités), jamais celle des autres
    public function test_the_detail_gives_the_member_his_own_dues(): void
    {
        $this->subscription($this->concert, $this->rakoto, guests: 2);
        $this->subscription($this->concert, $this->zafy, cancelledAt: '2026-12-04 10:00:00');
        $this->subscription($this->concert, $this->andria);
        $this->payment($this->concert, $this->rakoto, 10000, '2026-12-01');
        $this->payment($this->concert, $this->rakoto, 5000, '2026-12-03');
        $this->payment($this->concert, $this->rakoto, 2000, '2026-12-02', cancelled: true);
        $this->payment($this->concert, $this->zafy, 10000, '2026-12-02');
        $this->payment($this->concert, $this->andria, 10000, '2026-12-02');

        $expected = [
            [$this->rakoto, ['due' => 30000, 'paid' => 15000, 'remaining' => 15000, 'overpaid' => 0,],],
            [$this->zafy, ['due' => 0, 'paid' => 10000, 'remaining' => 0, 'overpaid' => 10000,],],
            [$this->andria, ['due' => 10000, 'paid' => 10000, 'remaining' => 0, 'overpaid' => 0,],],
            // Ni inscrit ni paiement : rien à dire
            [$this->nirina, null,],
        ];

        foreach ($expected as [$member, $dues]) {
            Sanctum::actingAs($member);
            $response = $this->getJson("/api/events/{$this->concert->uuid}")
                ->assertOk()
                ->assertJsonPath('data.dues_amount', 10000)
                ->assertJsonPath('data.me.dues', $dues)
                ->assertJsonPath('data.can.track_dues', false);
            $this->assertArrayNotHasKey('payments', $response->json('data'));
        }
    }

    public function test_the_detail_offers_the_dues_table_with_the_right_and_a_dues_amount(): void
    {
        $free = Event::factory()->withSubscriptions()->create();

        $this->getJson("/api/events/{$this->concert->uuid}")
            ->assertJsonPath('data.can.track_dues', true)
            ->assertJsonPath('data.me.dues', null);
        $this->getJson("/api/events/{$free->uuid}")
            ->assertJsonPath('data.dues_amount', null)
            ->assertJsonPath('data.can.track_dues', false);
    }

    // ── Formulaire de l'événement ───────────────────────────────────────

    public function test_an_event_is_created_with_dues(): void
    {
        $this->postJson('/api/events', $this->eventBody(['subscriptions_enabled' => true, 'dues_amount' => 15000,]))
            ->assertCreated()
            ->assertJsonPath('data.dues_amount', 15000)
            ->assertJsonPath('data.can.track_dues', true);

        $this->assertSame(15000, Event::latest('id')->first()->dues_amount);
    }

    // Une cotisation se paie par inscrit : sans inscriptions dans la même requête, elle est refusée
    public function test_dues_need_subscriptions(): void
    {
        $message = 'Une cotisation demande des inscriptions : activez les inscriptions ou retirez la cotisation.';

        foreach ([['dues_amount' => 5000,], ['subscriptions_enabled' => false, 'dues_amount' => 5000,],] as $body) {
            $this->postJson('/api/events', $this->eventBody($body))
                ->assertUnprocessable()
                ->assertJsonPath('errors.dues_amount.0', $message);
        }
        // Sans cotisation, rien à contrôler
        $this->postJson('/api/events', $this->eventBody(['subscriptions_enabled' => true, 'dues_amount' => null,]))
            ->assertCreated()
            ->assertJsonPath('data.dues_amount', null);
    }

    /**
     * @param  int|float|string  $amount
     */
    #[DataProvider('invalidDuesAmounts')]
    public function test_an_invalid_dues_amount_is_refused(mixed $amount, string $message): void
    {
        $this->postJson('/api/events', $this->eventBody(['subscriptions_enabled' => true, 'dues_amount' => $amount,]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.dues_amount.0', $message);
    }

    /**
     * @return array<string, array{int|float|string, string}>
     */
    public static function invalidDuesAmounts(): array
    {
        return [
            'nulle'       => [0, 'La cotisation doit être d\'au moins 1'.self::BEFORE_UNIT.'Ar.',],
            'négative'    => [-100, 'La cotisation doit être d\'au moins 1'.self::BEFORE_UNIT.'Ar.',],
            'décimale'    => [2500.5, 'La cotisation doit être un nombre entier d\'ariary.',],
            'en texte'    => ['dix mille', 'La cotisation doit être un nombre entier d\'ariary.',],
            'trop grande' => [10000001, 'La cotisation ne peut pas dépasser 10'.self::THOUSANDS.'000'.self::THOUSANDS.'000'.self::BEFORE_UNIT.'Ar.',],
        ];
    }

    // Le montant change même après des paiements ; sans la clé, il reste
    public function test_the_dues_amount_can_change_after_payments(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $this->payment($this->concert, $this->nirina, 10000, '2026-12-01');

        $this->updateConcert(['subscriptions_enabled' => true, 'dues_amount' => 8000,])
            ->assertOk()
            ->assertJsonPath('data.dues_amount', 8000);
        $this->dues($this->concert)->assertJsonPath('data.0.overpaid', 2000);

        $this->updateConcert(['subscriptions_enabled' => true,])->assertOk()->assertJsonPath('data.dues_amount', 8000);
        $this->updateConcert()->assertOk()->assertJsonPath('data.dues_amount', 8000);
    }

    // Retirer la cotisation, ou les inscriptions, qui la portent : refusé tant qu'il reste des paiements non annulés
    public function test_the_dues_cannot_be_removed_while_payments_remain(): void
    {
        $this->subscription($this->concert, $this->nirina);
        $payment = $this->payment($this->concert, $this->nirina, 10000, '2026-12-01');
        $message = 'Des paiements sont enregistrés pour cette cotisation : annulez-les avant de retirer la cotisation ou les inscriptions.';

        foreach ([['subscriptions_enabled' => true, 'dues_amount' => null,], ['subscriptions_enabled' => false,],] as $body) {
            $this->updateConcert($body)->assertUnprocessable()->assertJsonPath('errors.dues_amount.0', $message);
        }
        $this->assertSame(10000, $this->concert->refresh()->dues_amount);
        $this->assertTrue($this->concert->subscriptions_enabled);

        $this->cancelPayment($this->concert, $payment->id)->assertOk();
        $this->updateConcert(['subscriptions_enabled' => false,])->assertOk()->assertJsonPath('data.dues_amount', null);
        $this->assertFalse($this->concert->refresh()->subscriptions_enabled);
    }

    // Sans paiement, fermer les inscriptions retire la cotisation
    public function test_closing_the_subscriptions_removes_the_dues(): void
    {
        $this->updateConcert(['subscriptions_enabled' => false,])->assertOk()->assertJsonPath('data.dues_amount', null);
        $this->assertNull($this->concert->refresh()->dues_amount);
    }

    // ── Verrous ─────────────────────────────────────────────────────────

    // L'événement est verrouillé avant l'inscription (paiement) et avant le paiement (annulation) : deux paiements, ou un
    // paiement et une inscription modifiée, passent l'un après l'autre et le reste à payer est lu à jour
    public function test_the_event_is_locked_first_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $this->subscription($this->concert, $this->nirina);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $this->record($this->concert, $this->nirina, 4000)->assertCreated();
        $eventLock = $this->firstLock($queries, 'events');
        $subscriptionLock = $this->firstLock($queries, 'event_subscriptions');
        $this->assertNotNull($eventLock);
        $this->assertNotNull($subscriptionLock);
        $this->assertLessThan($subscriptionLock, $eventLock);

        $queries = [];
        $this->cancelPayment($this->concert, EventDuesPayment::sole()->id)->assertOk();
        $eventLock = $this->firstLock($queries, 'events');
        $paymentLock = $this->firstLock($queries, 'event_dues_payments');
        $this->assertNotNull($eventLock);
        $this->assertNotNull($paymentLock);
        $this->assertLessThan($paymentLock, $eventLock);
    }

    // ── Aides ───────────────────────────────────────────────────────────

    private function dues(Event $event): TestResponse
    {
        return $this->getJson("/api/events/{$event->uuid}/dues");
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(Event $event, User $member, int $amount, array $extra = []): TestResponse
    {
        return $this->postJson("/api/events/{$event->uuid}/dues/payments", [
            'member_id' => $member->id,
            'amount'    => $amount,
            'paid_on'   => '2026-12-05',
            ...$extra,
        ]);
    }

    private function cancelPayment(Event $event, int $paymentId): TestResponse
    {
        return $this->putJson("/api/events/{$event->uuid}/dues/payments/{$paymentId}/cancellation");
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function updateConcert(array $overrides = []): TestResponse
    {
        return $this->putJson("/api/events/{$this->concert->uuid}", [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Concert),
            'name'          => 'Concert de Noël',
            'date_start'    => '2026-12-20 17:00',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function eventBody(array $overrides = []): array
    {
        return [
            'event_type_id' => EventFactory::typeId(EventTypeCode::Concert),
            'name'          => 'Concert de Pâques',
            'date_start'    => '2027-04-04 17:00',
            ...$overrides,
        ];
    }

    private function subscription(
        Event $event,
        User $member,
        int $guests = 0,
        ?string $cancelledAt = null,
    ): EventSubscription {
        $subscription = EventSubscription::create([
            'event_id'      => $event->id,
            'user_id'       => $member->id,
            'subscribed_at' => now()->subDays(3),
            'cancelled_at'  => $cancelledAt,
        ]);

        for ($guest = 1; $guest <= $guests; $guest++) {
            $external = External::create([
                'last_name'  => "Invité {$guest} de {$member->last_name}",
                'type'       => ExternalType::Guest,
            ]);
            $subscription->guests()->attach($external->id, ['event_id' => $event->id,]);
        }

        return $subscription;
    }

    private function payment(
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

    /**
     * @return array{id: int, uuid: string, first_name: string, last_name: string}
     */
    private function person(User $user, string $firstName, string $lastName): array
    {
        return ['id' => $user->id, 'uuid' => $user->uuid, 'first_name' => $firstName, 'last_name' => $lastName,];
    }

    /**
     * @param  list<string>  $queries
     */
    private function firstLock(array $queries, string $table): ?int
    {
        return array_key_first(array_filter(
            $queries,
            fn (string $sql) => str_contains($sql, "from \"{$table}\"") && str_contains($sql, 'for update'),
        ));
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
