<?php

namespace Tests\Feature\Event;

use App\Enums\EventHistoryType;
use App\Enums\EventTypeCode;
use App\Enums\ExternalType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Commission;
use App\Models\Event;
use App\Models\EventDuesPayment;
use App\Models\EventExternalCheck;
use App\Models\EventHistoryEntry;
use App\Models\EventSubscription;
use App\Models\External;
use App\Models\User;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Historique des modifications d'un événement (KAN-123, décision Q28) : chaque changement d'une inscription, d'un paiement de
 * cotisation ou des présences y écrit une ligne (qui, quand, quoi, avec l'ancienne et la nouvelle valeur), la suppression
 * d'un externe aussi pour les événements qu'il quitte. `GET /api/events/{uuid}/history` les donne du plus récent au plus
 * ancien, au responsable et au droit « gérer les événements » ; les lignes des paiements demandent en plus « suivre les
 * cotisations ». Aucune route ne les modifie.
 */
class EventHistoryTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    // Espace fine insécable entre les milliers, espace insécable avant « Ar » (`Ariary::format`)
    private const string THOUSANDS = "\u{202F}";

    private const string BEFORE_UNIT = "\u{00A0}";

    private User $bureau;

    private User $nirina;

    private Event $concert;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
        // Le bureau gère les événements, saisit les présences et suit les cotisations (droits de départ)
        $this->bureau = $this->member('Rasoanaivo', 'Lalao', 'A', role: RoleName::Bureau);
        $this->nirina = $this->member('Nirina', 'Malala', 'A');
        $this->concert = Event::factory()
            ->ofType(EventTypeCode::Concert, 'Concert de Noël')
            ->startingAt('2026-12-20 14:00:00')
            ->withSubscriptions()
            ->create(['dues_amount' => 10000,]);
    }

    // ── Inscriptions ────────────────────────────────────────────────────

    public function test_a_subscription_is_written_with_its_reason_message_and_guests(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        $aina = $this->external('Andry', 'Aina');
        Sanctum::actingAs($this->nirina);

        $this->subscribe([
            'reason'    => 'invitation',
            'message'   => 'Avec ma famille',
            'guest_ids' => [$feno->id, $aina->id,],
        ])->assertOk();

        $this->assertSame([[
            'type'    => 'subscription_created',
            'author'  => 'Malala Nirina',
            'subject' => 'Malala Nirina',
            'lines'   => [
                ['label' => 'Motif', 'old' => null, 'new' => 'Invitation',],
                ['label' => 'Message', 'old' => null, 'new' => 'Avec ma famille',],
                ['label' => 'Invités', 'old' => null, 'new' => 'Aina Andry, Feno Rabe',],
            ],
        ],], $this->entries());
    }

    public function test_a_bare_subscription_is_written_without_detail(): void
    {
        Sanctum::actingAs($this->nirina);

        $this->subscribe()->assertOk();

        $this->assertSame([['type' => 'subscription_created', 'author' => 'Malala Nirina', 'subject' => 'Malala Nirina', 'lines' => [],],], $this->entries());
    }

    public function test_a_change_of_subscription_keeps_only_what_changes(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->nirina);
        $this->subscribe(['reason' => 'invitation', 'message' => 'Avec ma famille', 'guest_ids' => [$feno->id,],]);
        $this->travel(5)->minutes();

        $this->subscribe(['reason' => 'possible_absence', 'message' => 'Avec ma famille', 'guest_ids' => [],])->assertOk();

        $entries = $this->entries();
        $this->assertCount(2, $entries);
        $this->assertSame([
            'type'    => 'subscription_updated',
            'author'  => 'Malala Nirina',
            'subject' => 'Malala Nirina',
            'lines'   => [
                ['label' => 'Motif', 'old' => 'Invitation', 'new' => 'Absence possible',],
                ['label' => 'Invités', 'old' => 'Feno Rabe', 'new' => 'Aucun invité',],
            ],
        ], $entries[0]);
    }

    public function test_a_removed_reason_or_message_reads_without(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->nirina);
        $this->subscribe(['reason' => 'other', 'message' => 'Je préviendrai',]);

        $this->subscribe(['message' => '', 'guest_ids' => [$feno->id,],])->assertOk();

        $this->assertSame([
            ['label' => 'Motif', 'old' => 'Autre', 'new' => 'Sans motif',],
            ['label' => 'Message', 'old' => 'Je préviendrai', 'new' => 'Sans message',],
            ['label' => 'Invités', 'old' => 'Aucun invité', 'new' => 'Feno Rabe',],
        ], $this->entries()[0]['lines']);
    }

    // « Modifier mon inscription » sans rien changer, invités dans un autre ordre compris : aucune ligne
    public function test_a_change_that_changes_nothing_writes_nothing(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        $aina = $this->external('Andry', 'Aina');
        Sanctum::actingAs($this->nirina);
        $this->subscribe(['reason' => 'invitation', 'message' => 'Avec ma famille', 'guest_ids' => [$feno->id, $aina->id,],]);

        $this->subscribe(['reason' => 'invitation', 'message' => 'Avec ma famille', 'guest_ids' => [$aina->id, $feno->id,],])
            ->assertOk();

        $this->assertSame(['subscription_created',], array_column($this->entries(), 'type'));
    }

    // Critère du ticket : une inscription annulée reste visible dans l'historique
    public function test_a_cancelled_subscription_stays_in_the_history(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->nirina);
        $this->subscribe(['guest_ids' => [$feno->id,],]);
        $this->travel(5)->minutes();

        $this->cancel('Malade, désolée')->assertOk();

        $entries = $this->entries();
        $this->assertSame(['subscription_cancelled', 'subscription_created',], array_column($entries, 'type'));
        $this->assertSame([
            'type'    => 'subscription_cancelled',
            'author'  => 'Malala Nirina',
            'subject' => 'Malala Nirina',
            'lines'   => [
                ['label' => 'Message d\'annulation', 'old' => null, 'new' => 'Malade, désolée',],
                ['label' => 'Invités', 'old' => 'Feno Rabe', 'new' => 'Aucun invité',],
            ],
        ], $entries[0]);
    }

    public function test_a_subscription_taken_again_after_a_cancellation_is_written_as_such(): void
    {
        Sanctum::actingAs($this->nirina);
        $this->subscribe(['message' => 'Avec plaisir',]);
        $this->travel(5)->minutes();
        $this->cancel('Empêchée');
        $this->travel(5)->minutes();

        $this->subscribe(['message' => 'Finalement disponible',])->assertOk();

        $entries = $this->entries();
        $this->assertSame(
            ['subscription_resumed', 'subscription_cancelled', 'subscription_created',],
            array_column($entries, 'type'),
        );
        $this->assertSame([['label' => 'Message', 'old' => null, 'new' => 'Finalement disponible',],], $entries[0]['lines']);
    }

    // ── Paiements ───────────────────────────────────────────────────────

    public function test_a_payment_is_written_with_its_amount_day_and_comment(): void
    {
        $this->subscription($this->nirina);
        Sanctum::actingAs($this->bureau);

        $this->record(10000, ['paid_on' => '2026-12-01', 'comment' => 'Espèces, reçu 12',])->assertCreated();

        $this->assertSame([[
            'type'    => 'payment_recorded',
            'author'  => 'Lalao Rasoanaivo',
            'subject' => 'Malala Nirina',
            'lines'   => [
                ['label' => 'Montant', 'old' => null, 'new' => $this->ariary('10', '000'),],
                ['label' => 'Date du paiement', 'old' => null, 'new' => '1er décembre 2026',],
                ['label' => 'Commentaire', 'old' => null, 'new' => 'Espèces, reçu 12',],
            ],
        ],], $this->entries());
    }

    // Le paiement reste, annulé : une ligne, et rien de plus si on l'annule une seconde fois
    public function test_a_cancelled_payment_is_written_once(): void
    {
        $this->subscription($this->nirina);
        Sanctum::actingAs($this->bureau);
        $this->record(5000)->assertCreated();
        $payment = EventDuesPayment::query()->sole();
        $this->travel(5)->minutes();

        $this->cancelPayment($payment->id)->assertOk();
        $this->cancelPayment($payment->id)->assertOk();

        $entries = $this->entries();
        $this->assertSame(['payment_cancelled', 'payment_recorded',], array_column($entries, 'type'));
        $this->assertSame([
            'type'    => 'payment_cancelled',
            'author'  => 'Lalao Rasoanaivo',
            'subject' => 'Malala Nirina',
            'lines'   => [[
                'label' => 'Paiement de '.$this->ariary('5', '000').' du 5 décembre 2026',
                'old'   => 'Enregistré',
                'new'   => 'Annulé',
            ],],
        ], $entries[0]);
    }

    // ── Présences ───────────────────────────────────────────────────────

    // La première saisie dit qui est présent : les membres par nom, puis les externes
    public function test_the_first_record_of_attendances_lists_the_present_people(): void
    {
        $rehearsal = $this->todaysRehearsal();
        $andria = $this->member('Andria', 'Hery', 'T');
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->bureau);

        $this->recordAttendances($rehearsal, [$this->nirina->id, $andria->id,], [$feno->id,])->assertOk();

        $this->assertSame([[
            'type'    => 'attendances_recorded',
            'author'  => 'Lalao Rasoanaivo',
            'subject' => null,
            'lines'   => [
                ['label' => 'Hery Andria', 'old' => null, 'new' => 'Présent',],
                ['label' => 'Malala Nirina', 'old' => null, 'new' => 'Présent',],
                ['label' => 'Feno Rabe (externe)', 'old' => null, 'new' => 'Présent',],
            ],
        ],], $this->entries($rehearsal));
    }

    // La première saisie s'écrit même à 0 présent : elle fait passer l'événement en « Déjà saisis »
    public function test_a_first_record_with_nobody_present_is_written(): void
    {
        $rehearsal = $this->todaysRehearsal();
        Sanctum::actingAs($this->bureau);

        $this->recordAttendances($rehearsal, [])->assertOk();

        $this->assertSame([['type' => 'attendances_recorded', 'author' => 'Lalao Rasoanaivo', 'subject' => null, 'lines' => [],],], $this->entries($rehearsal));
    }

    public function test_a_correction_lists_who_changes(): void
    {
        $rehearsal = $this->todaysRehearsal();
        $andria = $this->member('Andria', 'Hery', 'T');
        $zafy = $this->member('Zafy', 'Lova', 'B');
        $feno = $this->external('Rabe', 'Feno');
        $aina = $this->external('Andry', 'Aina');
        Sanctum::actingAs($this->bureau);
        $this->recordAttendances($rehearsal, [$this->nirina->id, $zafy->id,], [$feno->id,]);
        $this->travel(5)->minutes();

        $this->recordAttendances($rehearsal, [$andria->id, $zafy->id,], [$aina->id,])->assertOk();

        $entries = $this->entries($rehearsal);
        $this->assertSame(['attendances_corrected', 'attendances_recorded',], array_column($entries, 'type'));
        $this->assertSame([
            ['label' => 'Hery Andria', 'old' => 'Absent', 'new' => 'Présent',],
            ['label' => 'Malala Nirina', 'old' => 'Présent', 'new' => 'Absent',],
            ['label' => 'Aina Andry (externe)', 'old' => 'Absent', 'new' => 'Présent',],
            ['label' => 'Feno Rabe (externe)', 'old' => 'Présent', 'new' => 'Absent',],
        ], $entries[0]['lines']);
    }

    // La même liste renvoyée, ou sans les externes (écran d'avant KAN-121 : leurs présences ne changent pas) : aucune ligne
    public function test_a_correction_that_changes_nothing_writes_nothing(): void
    {
        $rehearsal = $this->todaysRehearsal();
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->bureau);
        $this->recordAttendances($rehearsal, [$this->nirina->id,], [$feno->id,]);

        $this->recordAttendances($rehearsal, [$this->nirina->id,], [$feno->id,])->assertOk();
        $this->putJson("/api/events/{$rehearsal->uuid}/attendances", ['present_member_ids' => [$this->nirina->id,],])->assertOk();

        $this->assertSame(['attendances_recorded',], array_column($this->entries($rehearsal), 'type'));
    }

    // ── Suppression d'un externe ────────────────────────────────────────

    // Il quitte les invités et les présents sans passer par l'événement : l'historique de chacun le dit
    public function test_deleting_an_external_is_written_for_each_event_he_leaves(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        $aina = $this->external('Andry', 'Aina');
        $this->subscription($this->nirina, [$aina, $feno,]);
        $rehearsal = Event::factory()->startingAt('2026-12-04 14:00:00')->recorded()->create();
        EventExternalCheck::create(['event_id' => $rehearsal->id, 'external_id' => $feno->id,]);
        $untouched = Event::factory()->startingAt('2026-12-03 14:00:00')->recorded()->create();
        EventExternalCheck::create(['event_id' => $untouched->id, 'external_id' => $aina->id,]);
        Sanctum::actingAs($this->bureau);

        $this->deleteJson("/api/externals/{$feno->id}")->assertNoContent();

        $this->assertSame([[
            'type'    => 'external_deleted',
            'author'  => 'Lalao Rasoanaivo',
            'subject' => 'Feno Rabe',
            'lines'   => [['label' => 'Invités de Malala Nirina', 'old' => 'Aina Andry, Feno Rabe', 'new' => 'Aina Andry',],],
        ],], $this->entries());
        $this->assertSame([[
            'type'    => 'external_deleted',
            'author'  => 'Lalao Rasoanaivo',
            'subject' => 'Feno Rabe',
            'lines'   => [['label' => 'Présence', 'old' => 'Enregistrée', 'new' => 'Retirée',],],
        ],], $this->entries($rehearsal));
        $this->assertSame([], $this->entries($untouched));
    }

    public function test_an_external_who_was_the_only_guest_leaves_none(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        $this->subscription($this->nirina, [$feno,]);
        Sanctum::actingAs($this->bureau);

        $this->deleteJson("/api/externals/{$feno->id}")->assertNoContent();

        $this->assertSame(
            [['label' => 'Invités de Malala Nirina', 'old' => 'Feno Rabe', 'new' => 'Aucun invité',],],
            $this->entries()[0]['lines'],
        );
    }

    public function test_deleting_an_external_who_appears_nowhere_writes_nothing(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        Sanctum::actingAs($this->bureau);

        $this->deleteJson("/api/externals/{$feno->id}")->assertNoContent();

        $this->assertSame(0, EventHistoryEntry::query()->count());
    }

    // Une inscription et une saisie des présences verrouillent l'événement, puis les externes qu'elles citent ; la suppression
    // d'un externe, qui écrit dans l'historique de ces événements, les verrouille donc avant lui (sinon, impasse : l'une
    // tiendrait l'événement en attendant l'externe, l'autre l'externe en attendant l'événement)
    public function test_deleting_an_external_locks_its_events_before_it(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $feno = $this->external('Rabe', 'Feno');
        $this->subscription($this->nirina, [$feno,]);
        $rehearsal = Event::factory()->startingAt('2026-12-04 14:00:00')->recorded()->create();
        EventExternalCheck::create(['event_id' => $rehearsal->id, 'external_id' => $feno->id,]);
        Sanctum::actingAs($this->bureau);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query;
        });

        $this->deleteJson("/api/externals/{$feno->id}")->assertNoContent();

        $locks = [];
        foreach ($queries as $query) {
            if (preg_match('/^select .*? from "(\w+)".* for (share|update)$/s', $query->sql, $match) === 1) {
                $locks[] = ["{$match[1]} for {$match[2]}", $query->bindings,];
            }
        }
        $this->assertSame('events for update', $locks[0][0]);
        $this->assertEqualsCanonicalizing([$this->concert->id, $rehearsal->id,], $locks[0][1]);
        $this->assertSame(['externals for update',], array_column(array_slice($locks, 1), 0));
        $this->assertSame(2, EventHistoryEntry::query()->count());
    }

    // Les événements de l'externe sont lus deux fois : pour les verrouiller avant lui, puis, l'externe verrouillé, pour écrire
    // leurs lignes. La seconde lecture fait foi : un événement qu'il rejoint entre les deux (inscription ou saisie des présences
    // validée juste avant son verrou) reçoit sa ligne, sans avoir été verrouillé d'abord (revue de la PR)
    public function test_an_event_joined_between_the_locks_and_the_record_still_gets_its_line(): void
    {
        $feno = $this->external('Rabe', 'Feno');
        $this->subscription($this->nirina, [$feno,]);
        $rehearsal = Event::factory()->startingAt('2026-12-04 14:00:00')->recorded()->create();
        EventExternalCheck::create(['event_id' => $rehearsal->id, 'external_id' => $feno->id,]);
        // Lecture des verrous faite avant que l'externe rejoigne les deux événements
        $this->partialMock(EventSubscriptionRepository::class, function (MockInterface $subscriptions) {
            $subscriptions->shouldReceive('eventIdsHostingExternal')->once()->andReturn([]);
        });
        $this->partialMock(EventRepository::class, function (MockInterface $events) {
            $events->shouldReceive('eventIdsWithExternalPresent')->once()->andReturn([]);
            $events->shouldReceive('eventIdsWithExternalPresent')->passthru();
        });
        Sanctum::actingAs($this->bureau);

        $this->deleteJson("/api/externals/{$feno->id}")->assertNoContent();

        $this->assertSame(
            [['label' => 'Invités de Malala Nirina', 'old' => 'Feno Rabe', 'new' => 'Aucun invité',],],
            $this->entries()[0]['lines'],
        );
        $this->assertSame(
            [['label' => 'Présence', 'old' => 'Enregistrée', 'new' => 'Retirée',],],
            $this->entries($rehearsal)[0]['lines'],
        );
    }

    // Invités des inscriptions et auteur lus une fois, quel que soit le nombre d'événements de l'externe : seules les lignes
    // écrites s'ajoutent, une par événement (revue de la PR)
    public function test_deleting_an_external_reads_a_constant_number_of_queries(): void
    {
        Sanctum::actingAs($this->bureau);
        // Les droits du compte sont lus à la première requête, puis gardés pour lui
        $this->deleteJson("/api/externals/{$this->external('Zafy', 'Toky')->id}")->assertNoContent();
        $few = $this->countDeletionReads($this->externalIn(1));

        $this->assertSame($few, $this->countDeletionReads($this->externalIn(3)));
        $this->assertSame(4, EventHistoryEntry::query()->count());
    }

    // ── Lecture ─────────────────────────────────────────────────────────

    // Du plus récent au plus ancien ; dans une même seconde, de la dernière écrite à la première
    public function test_the_history_reads_from_the_most_recent(): void
    {
        $first = $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00');
        $last = $this->entry(EventHistoryType::AttendancesRecorded, '2026-12-04 18:30:00');
        $sameSecondFirst = $this->entry(EventHistoryType::SubscriptionUpdated, '2026-12-02 09:00:00');
        $sameSecondLast = $this->entry(EventHistoryType::SubscriptionCancelled, '2026-12-02 09:00:00');
        Sanctum::actingAs($this->bureau);

        $response = $this->history()->assertOk();

        $this->assertSame(
            [$last->id, $sameSecondLast->id, $sameSecondFirst->id, $first->id,],
            array_column($response->json('data'), 'id'),
        );
        $response->assertJsonPath('data.0', [
            'id'         => $last->id,
            'type'       => 'attendances_recorded',
            'created_at' => '2026-12-04T18:30:00+00:00',
            'author'     => 'Lalao Rasoanaivo',
            'subject'    => null,
            'lines'      => [['label' => 'Malala Nirina', 'old' => null, 'new' => 'Présent',],],
        ]);
    }

    public function test_the_history_reads_20_lines_per_page(): void
    {
        for ($minute = 0; $minute < 25; $minute++) {
            $this->entry(EventHistoryType::SubscriptionUpdated, Carbon::parse('2026-12-01 08:00:00')->addMinutes($minute));
        }
        Sanctum::actingAs($this->bureau);

        $this->history()->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 25);
        $this->history(2)->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('meta.current_page', 2);
    }

    // Les lignes d'un autre événement n'y sont pas
    public function test_the_history_is_the_one_of_the_event(): void
    {
        $other = Event::factory()->startingAt('2026-12-12 14:00:00')->create();
        $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00', $other);
        $mine = $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00');
        Sanctum::actingAs($this->bureau);

        $this->assertSame([$mine->id,], array_column($this->history()->json('data'), 'id'));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function readers(): array
    {
        return [
            'le bureau (gérer les événements)' => ['bureau', 200,],
            'l\'admin'                         => ['admin', 200,],
            'le responsable, sans droit'       => ['manager', 200,],
            'un droit donné par commission'    => ['commission', 200,],
            'un autre membre'                  => ['member', 403,],
            'un compte sans rôle'              => ['without_role', 403,],
        ];
    }

    #[DataProvider('readers')]
    public function test_who_reads_the_history(string $reader, int $status): void
    {
        $manager = $this->member('Rabe', 'Mialy', 'S');
        $this->concert->update(['manager_id' => $manager->id,]);
        $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00');
        Sanctum::actingAs(match ($reader) {
            'bureau'       => $this->bureau,
            'admin'        => $this->userWithRole(RoleName::Admin),
            'manager'      => $manager,
            'commission'   => $this->withRightFromACommission(PermissionName::ManageEvents),
            'member'       => $this->nirina,
            'without_role' => User::factory()->create(),
        });

        $this->history()->assertStatus($status);
    }

    public function test_a_guest_or_a_pending_account_is_refused(): void
    {
        $this->history()->assertUnauthorized();

        Sanctum::actingAs($this->member('Attente', 'Fara', 'S', UserStatus::Pending, RoleName::Bureau));
        $this->history()->assertForbidden();
    }

    // Critère de la décision Q28 : les lignes des paiements, seulement avec « suivre les cotisations »
    public function test_the_payment_lines_need_the_right_to_track_dues(): void
    {
        $manager = $this->member('Rabe', 'Mialy', 'S');
        $this->concert->update(['manager_id' => $manager->id,]);
        $subscription = $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00');
        $this->entry(EventHistoryType::PaymentRecorded, '2026-12-02 08:00:00');
        $this->entry(EventHistoryType::PaymentCancelled, '2026-12-03 08:00:00');

        foreach ([$manager, $this->withRightFromACommission(PermissionName::ManageEvents),] as $reader) {
            Sanctum::actingAs($reader);
            $this->history()->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $subscription->id);
        }

        $treasurer = $this->withRightFromACommission(PermissionName::ManageEvents, PermissionName::TrackDues);
        foreach ([$this->bureau, $treasurer,] as $reader) {
            Sanctum::actingAs($reader);
            $this->history()->assertOk()->assertJsonPath('meta.total', 3);
        }
    }

    // Le 403 d'un compte sans rôle passe avant le 404 (contrôle de la route) ; un événement inconnu donne un 404
    public function test_an_unknown_event_gives_a_404(): void
    {
        $unknown = '0d8a1c2e-5b7f-4e3a-9c6d-2f1e0a9b8c7d';
        Sanctum::actingAs($this->bureau);
        $this->getJson("/api/events/{$unknown}/history")->assertNotFound();
        $this->getJson('/api/events/123/history')->assertNotFound();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/events/{$unknown}/history")->assertForbidden();
    }

    // Critère du ticket : l'historique ne se modifie pas (aucune route d'écriture)
    public function test_the_history_cannot_be_changed(): void
    {
        $entry = $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $url = "/api/events/{$this->concert->uuid}/history";

        $this->postJson($url, ['type' => 'subscription_created',])->assertMethodNotAllowed();
        $this->putJson($url, [])->assertMethodNotAllowed();
        $this->patchJson($url, [])->assertMethodNotAllowed();
        $this->deleteJson($url)->assertMethodNotAllowed();
        $this->deleteJson("{$url}/{$entry->id}")->assertNotFound();

        $this->assertSame(1, EventHistoryEntry::query()->count());
    }

    // Noms figés à l'écriture : un compte renommé ou supprimé ne change pas ce qui est écrit
    public function test_names_stay_as_they_were_written(): void
    {
        Sanctum::actingAs($this->nirina);
        $this->subscribe()->assertOk();
        $this->nirina->update(['last_name' => 'Nirina-Rabe',]);
        $author = User::factory()->create(['last_name' => 'Ancien',]);
        $entry = $this->entry(EventHistoryType::SubscriptionCreated, '2026-12-01 08:00:00', author: $author);

        $author->delete();

        $this->assertNull($entry->refresh()->author_id);
        Sanctum::actingAs($this->bureau);
        $this->assertSame(
            [['Malala Nirina', 'Malala Nirina',], ['Ancien', 'Malala Nirina',],],
            array_map(fn (array $line) => [$line['author'], $line['subject'],], $this->history()->json('data')),
        );
    }

    // La fiche dit à qui l'historique s'ouvre (`can.view_history`)
    public function test_the_detail_tells_who_reads_the_history(): void
    {
        $manager = $this->member('Rabe', 'Mialy', 'S');
        $this->concert->update(['manager_id' => $manager->id,]);

        foreach ([[$manager, true,], [$this->bureau, true,], [$this->nirina, false,],] as [$reader, $expected]) {
            Sanctum::actingAs($reader);
            $this->getJson("/api/events/{$this->concert->uuid}")->assertJsonPath('data.can.view_history', $expected);
        }
    }

    // ── Aides ───────────────────────────────────────────────────────────

    /**
     * Lignes de l'événement, de la plus récente à la plus ancienne, sans l'identifiant ni l'instant.
     *
     * @return list<array{type: string, author: string, subject: string|null, lines: list<array<string, string|null>>}>
     */
    private function entries(?Event $event = null): array
    {
        return EventHistoryEntry::query()
            ->where('event_id', ($event ?? $this->concert)->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (EventHistoryEntry $entry) => [
                'type'    => $entry->type->value,
                'author'  => $entry->author_name,
                'subject' => $entry->subject_name,
                'lines'   => $entry->lines,
            ])
            ->all();
    }

    private function entry(
        EventHistoryType $type,
        Carbon|string $at,
        ?Event $event = null,
        ?User $author = null,
    ): EventHistoryEntry {
        $author ??= $this->bureau;
        $isPayment = in_array($type, EventHistoryType::payments(), true);
        $isAttendance = in_array($type, [EventHistoryType::AttendancesRecorded, EventHistoryType::AttendancesCorrected,], true);

        return EventHistoryEntry::create([
            'event_id'     => ($event ?? $this->concert)->id,
            'type'         => $type,
            'author_id'    => $author->id,
            'author_name'  => trim($author->firstnames()->pluck('first_name')->implode(' ').' '.$author->last_name),
            'subject_name' => $isAttendance ? null : 'Malala Nirina',
            'lines'        => [[
                'label' => $isPayment ? 'Montant' : ($isAttendance ? 'Malala Nirina' : 'Message'),
                'old'   => null,
                'new'   => $isPayment ? $this->ariary('5', '000') : ($isAttendance ? 'Présent' : 'Avec plaisir'),
            ],],
            'created_at'   => $at,
        ]);
    }

    // Membre qui reçoit les droits par une commission
    private function withRightFromACommission(PermissionName ...$rights): User
    {
        $member = $this->member('Commission', 'Hasina', 'T');
        $commission = Commission::create(['name' => 'Commission '.Commission::query()->count(),]);
        $commission->givePermissionTo(array_map(fn (PermissionName $right) => $right->value, $rights));
        $commission->members()->attach($member->id);

        return $member;
    }

    private function todaysRehearsal(): Event
    {
        return Event::factory()->ofType(EventTypeCode::Repetition, 'Répétition')->startingAt('2026-12-05 09:00:00')->create();
    }

    private function external(string $lastName, string $firstName): External
    {
        return External::create(['last_name' => $lastName, 'first_name' => $firstName, 'type' => ExternalType::Guest,]);
    }

    // Externe invité, avec un autre, par Malala Nirina à autant de nouveaux événements, et présent à chacun
    private function externalIn(int $events): External
    {
        $external = $this->external('Rabe', 'Feno');

        foreach (range(1, $events) as $day) {
            $event = Event::factory()->startingAt(sprintf('2026-12-%02d 14:00:00', 20 + $day))->withSubscriptions()->create();
            $subscription = EventSubscription::create([
                'event_id'      => $event->id,
                'user_id'       => $this->nirina->id,
                'subscribed_at' => now()->subDays(3),
            ]);
            $subscription->guests()->attach([
                $external->id                              => ['event_id' => $event->id,],
                $this->external('Andry', "Aina {$day}")->id => ['event_id' => $event->id,],
            ]);
            EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $external->id,]);
        }

        return $external;
    }

    // Requêtes de la suppression de l'externe, sans l'écriture des lignes de l'historique (une par événement)
    private function countDeletionReads(External $external): int
    {
        $count = 0;
        DB::listen(function (QueryExecuted $query) use (&$count) {
            if (!str_starts_with($query->sql, 'insert into "event_history_entries"')) {
                $count++;
            }
        });
        $this->deleteJson("/api/externals/{$external->id}")->assertNoContent();

        return $count;
    }

    /**
     * @param  list<External>  $guests
     */
    private function subscription(User $member, array $guests = []): EventSubscription
    {
        $subscription = EventSubscription::create([
            'event_id'      => $this->concert->id,
            'user_id'       => $member->id,
            'subscribed_at' => now()->subDays(3),
        ]);

        foreach ($guests as $guest) {
            $subscription->guests()->attach($guest->id, ['event_id' => $this->concert->id,]);
        }

        return $subscription;
    }

    private function ariary(string $thousands, string $units): string
    {
        return $thousands.self::THOUSANDS.$units.self::BEFORE_UNIT.'Ar';
    }

    private function history(int $page = 1): TestResponse
    {
        return $this->getJson("/api/events/{$this->concert->uuid}/history?page={$page}");
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function subscribe(array $body = []): TestResponse
    {
        return $this->putJson("/api/events/{$this->concert->uuid}/subscription", $body);
    }

    private function cancel(string $message): TestResponse
    {
        return $this->putJson("/api/events/{$this->concert->uuid}/subscription/cancellation", ['message' => $message,]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(int $amount, array $extra = []): TestResponse
    {
        return $this->postJson("/api/events/{$this->concert->uuid}/dues/payments", [
            'member_id' => $this->nirina->id,
            'amount'    => $amount,
            'paid_on'   => '2026-12-05',
            ...$extra,
        ]);
    }

    private function cancelPayment(int $paymentId): TestResponse
    {
        return $this->putJson("/api/events/{$this->concert->uuid}/dues/payments/{$paymentId}/cancellation");
    }

    /**
     * @param  list<int>  $memberIds
     * @param  list<int>|null  $externalIds
     */
    private function recordAttendances(Event $event, array $memberIds, ?array $externalIds = null): TestResponse
    {
        return $this->putJson("/api/events/{$event->uuid}/attendances", [
            'present_member_ids' => $memberIds,
            ...($externalIds === null ? [] : ['present_external_ids' => $externalIds,]),
        ]);
    }
}
