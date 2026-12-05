<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\ExternalType;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventCheck;
use App\Models\EventExternalCheck;
use App\Models\EventSubscription;
use App\Models\External;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Saisie des présences sur le tableau des inscrits (KAN-121) : `GET /api/events/{event}/attendances` porte le type, le lieu
 * et le réglage des inscriptions de l'événement, le surnom et l'inscription de chaque membre, et les externes attendus
 * (invités) ou présents ; `PUT` enregistre aussi les externes présents (`present_external_ids`). Leurs présences, à part de
 * celles des membres, ne comptent jamais dans les compteurs, les classements ni l'historique.
 */
class EventAttendancesSubscribersTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private User $secretary;

    protected function setUp(): void
    {
        parent::setUp();

        // Samedi 5 décembre 2026, 14 h à Antananarivo (11 h UTC)
        $this->travelTo(Carbon::parse('2026-12-05 11:00:00', 'UTC'));
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
        $this->secretary = $this->member('Bureau', 'Nivo', 'A', role: RoleName::Bureau);
        Sanctum::actingAs($this->secretary);
    }

    // ── Lecture ─────────────────────────────────────────────────────────

    public function test_the_header_gives_the_type_the_end_the_place_and_the_subscriptions_setting(): void
    {
        $event = Event::factory()
            ->ofType(EventTypeCode::Concert, 'Concert de Noël')
            ->startingAt('2026-12-05 09:00:00')
            ->at('Cathédrale d\'Andohalo')
            ->withSubscriptions()
            ->create(['date_end' => '2026-12-05 12:00:00',]);

        $response = $this->getJson("/api/events/{$event->uuid}/attendances")
            ->assertOk()
            ->assertJsonPath('data.event.uuid', $event->uuid)
            ->assertJsonPath('data.event.name', 'Concert de Noël')
            ->assertJsonPath('data.event.type.code', 'concert')
            ->assertJsonPath('data.event.place.name', 'Cathédrale d\'Andohalo')
            ->assertJsonPath('data.event.subscriptions_enabled', true);

        $this->assertStringStartsWith('2026-12-05T12:00:00', $response->json('data.event.date_end'));
        $this->assertSame(['id', 'name', 'color', 'code', 'hidden',], array_keys($response->json('data.event.type')));
        $this->assertSame(['id', 'name',], array_keys($response->json('data.event.place')));
    }

    public function test_an_event_without_place_nor_subscriptions(): void
    {
        $event = Event::factory()->startingAt('2026-12-05 09:00:00')->create();

        $this->getJson("/api/events/{$event->uuid}/attendances")
            ->assertOk()
            ->assertJsonPath('data.event.type.code', 'repetition')
            ->assertJsonPath('data.event.place', null)
            ->assertJsonPath('data.event.date_end', null)
            ->assertJsonPath('data.event.subscriptions_enabled', false)
            ->assertJsonPath('data.externals', []);
    }

    public function test_each_member_has_a_nick_name_and_says_whether_they_are_subscribed(): void
    {
        $event = $this->concert();
        $subscribed = $this->member('Rakoto', 'Fara', 'S');
        $subscribed->update(['nick_name' => 'Fafa',]);
        $cancelled = $this->member('Rabe', 'Tiana', 'T');
        $other = $this->member('Andria', 'Hery', 'B');
        $this->subscription($event, $subscribed);
        $this->subscription($event, $cancelled, cancelled: true);

        $response = $this->getJson("/api/events/{$event->uuid}/attendances")->assertOk();
        $row = fn (User $member) => collect($response->json('data.members'))->firstWhere('id', $member->id);

        $this->assertSame('Fafa', $row($subscribed)['nick_name']);
        $this->assertTrue($row($subscribed)['subscribed']);
        // Une inscription annulée ne compte plus
        $this->assertFalse($row($cancelled)['subscribed']);
        $this->assertFalse($row($other)['subscribed']);
        $this->assertNull($row($other)['nick_name']);
        $this->assertSame(
            ['id', 'last_name', 'first_name', 'voice_group', 'voice', 'nick_name', 'subscribed', 'present',],
            array_keys($row($subscribed)),
        );
    }

    public function test_the_externals_are_the_guests_and_the_externals_already_present(): void
    {
        $event = $this->concert();
        $host = $this->member('Rakoto', 'Fara', 'S');
        $sister = $this->external('Rakoto', 'Volana', ExternalType::Family);
        $friend = $this->external('Andria', 'Hery', ExternalType::Guest);
        $musician = $this->external('Ravelo', null, ExternalType::Musician);
        $this->external('Inconnu', 'Lova', ExternalType::Guest);
        $this->subscription($event, $host, guests: [$sister, $friend,]);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $sister->id,]);

        $response = $this->getJson("/api/events/{$event->uuid}/attendances")
            ->assertOk()
            // Les externes ne comptent pas dans « 0 / 2 présents »
            ->assertJsonPath('data.present_count', 0)
            ->assertJsonPath('data.total_count', 2);

        // Par nom puis prénom ; ni l'externe sans lien avec l'événement, ni téléphone ni rattachement
        $this->assertSame([
            ['id' => $friend->id, 'last_name' => 'Andria', 'first_name' => 'Hery', 'type' => 'guest', 'guest_of' => $host->id, 'present' => false,],
            ['id' => $sister->id, 'last_name' => 'Rakoto', 'first_name' => 'Volana', 'type' => 'family', 'guest_of' => $host->id, 'present' => true,],
            ['id' => $musician->id, 'last_name' => 'Ravelo', 'first_name' => null, 'type' => 'musician', 'guest_of' => null, 'present' => true,],
        ], $response->json('data.externals'));
    }

    // ── Enregistrement ──────────────────────────────────────────────────

    public function test_the_externals_present_are_recorded_with_the_members(): void
    {
        $event = $this->concert();
        $member = $this->member('Rakoto', 'Fara', 'S');
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);

        $this->putJson("/api/events/{$event->uuid}/attendances", [
            'present_member_ids'   => [$member->id,],
            'present_external_ids' => [$guest->id, $musician->id,],
        ])
            ->assertOk()
            ->assertJsonPath('data.present_count', 1)
            ->assertJsonPath('data.externals.0.id', $guest->id)
            ->assertJsonPath('data.externals.0.present', true)
            ->assertJsonPath('data.externals.1.id', $musician->id);

        $this->assertSame([$member->id,], EventCheck::where('event_id', $event->id)->pluck('user_id')->all());
        $this->assertEqualsCanonicalizing([$guest->id, $musician->id,], $this->presentExternalIds($event));
        $this->assertNotNull($event->fresh()->attendances_recorded_at);
    }

    public function test_a_corrected_list_removes_the_unchecked_externals(): void
    {
        $event = $this->concert();
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $guest->id,]);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);
        $first = EventExternalCheck::where('external_id', $guest->id)->value('id');

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [], 'present_external_ids' => [$guest->id,],])
            ->assertOk();

        // La présence gardée n'est pas réécrite
        $this->assertSame([$first,], EventExternalCheck::where('event_id', $event->id)->pluck('id')->all());

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [], 'present_external_ids' => [],])
            ->assertOk()
            ->assertJsonPath('data.externals', []);
        $this->assertSame([], $this->presentExternalIds($event));
    }

    // Écran d'avant KAN-121 : sans la clé, les présences des externes ne changent pas
    public function test_without_the_key_the_externals_present_are_kept(): void
    {
        $event = $this->concert();
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [],])->assertOk();

        $this->assertSame([$musician->id,], $this->presentExternalIds($event));
    }

    public function test_the_presences_of_other_events_are_not_touched(): void
    {
        $event = $this->concert();
        $other = Event::factory()->startingAt('2026-12-05 09:30:00')->create();
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $other->id, 'external_id' => $musician->id,]);

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [], 'present_external_ids' => [],])
            ->assertOk();

        $this->assertSame([$musician->id,], $this->presentExternalIds($other));
    }

    public function test_an_unknown_external_is_refused_and_nothing_is_recorded(): void
    {
        $event = $this->concert();
        $member = $this->member('Rakoto', 'Fara', 'S');
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);

        $this->putJson("/api/events/{$event->uuid}/attendances", [
            'present_member_ids'   => [$member->id,],
            'present_external_ids' => [$guest->id, $guest->id + 100,],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'present_external_ids' => 'Un externe coché ne fait plus partie des externes : rechargez la liste.',
            ]);

        $this->assertSame([], EventCheck::where('event_id', $event->id)->pluck('user_id')->all());
        $this->assertSame([], $this->presentExternalIds($event));
        $this->assertNull($event->fresh()->attendances_recorded_at);
    }

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public static function invalidExternalLists(): array
    {
        return [
            'pas une liste'         => ['1', 'present_external_ids', 'La liste des externes présents doit être une liste.',],
            'clés nommées'          => [['a' => 1,], 'present_external_ids', 'La liste des externes présents doit être une liste.',],
            'externe en double'     => [[1, 1,], 'present_external_ids.1', 'Un externe ne peut être présent qu\'une fois par événement.',],
            'identifiant en texte'  => [['abc',], 'present_external_ids.0', 'Chaque identifiant d\'externe doit être un nombre entier.',],
            'identifiant nul'       => [[0,], 'present_external_ids.0', 'Chaque identifiant d\'externe doit être supérieur ou égal à 1.',],
            'identifiant trop long' => [['1000000000000000000',], 'present_external_ids.0', 'Cet externe n\'existe pas : choisissez-le dans la liste des externes.',],
        ];
    }

    #[DataProvider('invalidExternalLists')]
    public function test_an_invalid_list_of_externals_is_refused(mixed $externals, string $field, string $message): void
    {
        $event = $this->concert();

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [], 'present_external_ids' => $externals,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    public function test_a_member_cannot_record_the_externals(): void
    {
        $event = $this->concert();
        $guest = $this->external('Andria', 'Hery', ExternalType::Guest);
        Sanctum::actingAs($this->member('Rakoto', 'Fara', 'S'));

        $this->putJson("/api/events/{$event->uuid}/attendances", ['present_member_ids' => [], 'present_external_ids' => [$guest->id,],])
            ->assertForbidden();
        $this->assertSame([], $this->presentExternalIds($event));
    }

    // ── Hors des classements ────────────────────────────────────────────

    public function test_the_externals_never_count_in_the_rankings_nor_the_history(): void
    {
        $repetition = Event::factory()->startingAt('2026-12-05 09:00:00')->create();
        $member = $this->member('Rakoto', 'Fara', 'S');
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);

        $this->putJson("/api/events/{$repetition->uuid}/attendances", [
            'present_member_ids'   => [$member->id,],
            'present_external_ids' => [$musician->id,],
        ])->assertOk();

        $this->getJson('/api/rankings/attendance')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $member->id)
            ->assertJsonPath('data.0.total', 1);

        Sanctum::actingAs($member);
        $this->getJson('/api/me/attendances')
            ->assertOk()
            ->assertJsonPath('meta.summary.present', 1)
            ->assertJsonPath('meta.summary.events', 1);
    }

    // ── Suppression ─────────────────────────────────────────────────────

    // Un événement où seuls des externes sont présents ne se supprime pas : il s'annule
    public function test_an_event_with_external_presences_cannot_be_deleted(): void
    {
        $event = Event::factory()->startingAt('2026-12-05 09:00:00')->create();
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);
        Sanctum::actingAs($this->member('Admin', 'Lova', 'B', role: RoleName::Admin));

        $this->getJson("/api/events/{$event->uuid}")->assertOk()->assertJsonPath('data.can.delete', false);
        $this->deleteJson("/api/events/{$event->uuid}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event' => 'Cet événement a des présences, des inscriptions ou des paiements : annulez-le plutôt.',]);
        $this->assertDatabaseHas('event_external_checks', ['event_id' => $event->id, 'external_id' => $musician->id,]);
    }

    public function test_deleting_an_external_removes_their_presences(): void
    {
        $event = $this->concert();
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);

        $musician->delete();

        $this->assertSame([], $this->presentExternalIds($event));
    }

    public function test_the_database_refuses_a_second_presence_of_an_external_for_the_same_event(): void
    {
        $event = $this->concert();
        $musician = $this->external('Ravelo', 'Njaka', ExternalType::Musician);
        EventExternalCheck::create(['event_id' => $event->id, 'external_id' => $musician->id,]);

        $this->expectException(QueryException::class);

        DB::table('event_external_checks')->insert(['event_id' => $event->id, 'external_id' => $musician->id,]);
    }

    // ── Aides ───────────────────────────────────────────────────────────

    private function concert(): Event
    {
        return Event::factory()
            ->ofType(EventTypeCode::Concert, 'Concert de Noël')
            ->startingAt('2026-12-05 09:00:00')
            ->withSubscriptions()
            ->create();
    }

    /**
     * @param  list<External>  $guests
     */
    private function subscription(Event $event, User $member, array $guests = [], bool $cancelled = false): EventSubscription
    {
        $subscription = EventSubscription::create([
            'event_id'      => $event->id,
            'user_id'       => $member->id,
            'subscribed_at' => now()->subDay(),
            'has_paid'      => false,
            'cancelled_at'  => $cancelled ? now()->subHour() : null,
        ]);

        foreach ($guests as $guest) {
            $subscription->guests()->attach($guest->id, ['event_id' => $event->id,]);
        }

        return $subscription;
    }

    private function external(string $lastName, ?string $firstName, ExternalType $type): External
    {
        return External::create(['last_name' => $lastName, 'first_name' => $firstName, 'type' => $type,]);
    }

    /**
     * @return list<int>
     */
    private function presentExternalIds(Event $event): array
    {
        return EventExternalCheck::where('event_id', $event->id)->orderBy('external_id')->pluck('external_id')->all();
    }
}
