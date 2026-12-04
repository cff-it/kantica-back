<?php

namespace Tests\Feature\Event;

use App\Enums\EventTypeCode;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

/**
 * Types d'événements (KAN-117, « Réglages des événements ») : `GET /api/event-types` pour tout membre, `PUT /api/event-types`
 * (la liste complète, dans l'ordre) avec le droit « gérer les événements ». Un type ne se supprime pas : il se masque ; la
 * répétition ne se masque pas.
 */
class EventTypesTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_starting_types_are_listed_in_order(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->getJson('/api/event-types')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $this->id('repetition'), 'name' => 'Répétition', 'color' => '#3a6fc9', 'code' => 'repetition', 'hidden' => false,],
                ['id' => $this->id('messe'), 'name' => 'Messe', 'color' => '#2e7d5b', 'code' => 'messe', 'hidden' => false,],
                ['id' => $this->id('concert'), 'name' => 'Concert', 'color' => '#8a5a00', 'code' => 'concert', 'hidden' => false,],
                ['id' => $this->id('recollection'), 'name' => 'Récollection', 'color' => '#6b3fa0', 'code' => 'recollection', 'hidden' => false,],
                ['id' => $this->id('autre'), 'name' => 'Événement particulier', 'color' => '#5f6675', 'code' => 'autre', 'hidden' => false,],
            ],]);
    }

    // Tout membre lit la liste (filtre de la liste des événements) ; un compte sans rôle, non
    public function test_every_role_reads_the_types(): void
    {
        foreach ([RoleName::Member, RoleName::Bureau, RoleName::Admin,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));

            $this->getJson('/api/event-types')->assertOk()->assertJsonCount(5, 'data');
        }

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/event-types')->assertForbidden();
    }

    public function test_the_bureau_renames_recolors_reorders_hides_and_adds_types(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->putJson('/api/event-types', ['types' => [
            $this->type('messe', ['name' => 'Messe chantée',]),
            $this->type('repetition'),
            ['name' => 'Sortie', 'color' => '#ABCDEF', 'hidden' => false,],
            $this->type('concert', ['color' => '#112233',]),
            $this->type('recollection', ['hidden' => true,]),
            $this->type('autre'),
        ],])->assertOk();

        $added = EventType::query()->where('name', 'Sortie')->sole();
        $response->assertJsonPath('data.*.name', ['Messe chantée', 'Répétition', 'Sortie', 'Concert', 'Récollection', 'Événement particulier',])
            ->assertJsonPath('data.2', ['id' => $added->id, 'name' => 'Sortie', 'color' => '#abcdef', 'code' => null, 'hidden' => false,])
            ->assertJsonPath('data.3.color', '#112233')
            ->assertJsonPath('data.4.hidden', true);
        $this->getJson('/api/event-types')->assertJsonPath('data.*.id', [
            $this->id('messe'), $this->id('repetition'), $added->id, $this->id('concert'), $this->id('recollection'), $this->id('autre'),
        ]);
        // Les codes ne changent pas : la répétition reste celle que compte le classement
        $this->assertSame('repetition', EventType::find($this->id('repetition'))->code->value);
    }

    // Un type masqué garde ses événements, et ceux-ci son nom ; il n'est plus proposé pour un nouvel événement
    public function test_a_hidden_type_keeps_its_events(): void
    {
        $concert = Event::factory()->ofType(EventTypeCode::Concert, 'Concert de Noël')->create();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/event-types', ['types' => $this->startingTypes(['concert' => ['hidden' => true,],]),])->assertOk();

        $this->getJson("/api/events/{$concert->uuid}")->assertJsonPath('data.type.name', 'Concert')->assertJsonPath('data.type.hidden', true);
        $this->postJson('/api/events', [
            'event_type_id' => $this->id('concert'),
            'name'          => 'Concert',
            'date_start'    => '2026-12-20 17:00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['event_type_id',]);
    }

    // Deux types échangent leurs noms d'un seul envoi : la règle d'unicité porte sur la liste envoyée
    public function test_two_types_swap_their_names(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/event-types', ['types' => $this->startingTypes([
            'concert'      => ['name' => 'Récollection',],
            'recollection' => ['name' => 'Concert',],
        ]),])->assertOk();

        $this->assertSame('Récollection', EventType::find($this->id('concert'))->name);
        $this->assertSame('Concert', EventType::find($this->id('recollection'))->name);
    }

    public function test_a_type_cannot_be_left_out(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $types = $this->startingTypes();
        unset($types[3]);

        $this->putJson('/api/event-types', ['types' => array_values($types),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types' => 'Un type d\'événement ne se supprime pas : masquez-le.',]);
        $this->assertSame(5, EventType::count());
    }

    // La répétition ne se masque pas : le classement de présence la compte (KAN-122)
    public function test_the_rehearsal_cannot_be_hidden(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/event-types', ['types' => $this->startingTypes(['repetition' => ['hidden' => true,],]),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types.0.hidden' => 'La répétition ne se masque pas : le classement de présence la compte.',]);
        $this->assertFalse(EventType::find($this->id('repetition'))->hidden);
    }

    // Les noms sont distincts sans casse ni accents, y compris un type ajouté
    public function test_two_types_cannot_have_the_same_name(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/event-types', ['types' => [
            ...$this->startingTypes(),
            ['name' => ' recollection ', 'color' => '#123456', 'hidden' => false,],
        ],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types.5.name' => 'Ce nom est déjà dans la liste.',]);
        $this->assertSame(5, EventType::count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_an_invalid_list_is_refused(array $payload, string $errorKey): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/event-types', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey,]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        $type = ['name' => 'Sortie', 'color' => '#123456', 'hidden' => false,];

        return [
            'liste absente'      => [[], 'types',],
            'liste vide'         => [['types' => [],], 'types',],
            'liste en objet'     => [['types' => ['a' => $type,],], 'types',],
            'nom absent'         => [['types' => [[...$type, 'name' => '',],],], 'types.0.name',],
            'nom trop long'      => [['types' => [[...$type, 'name' => str_repeat('a', 51),],],], 'types.0.name',],
            'couleur sans dièse' => [['types' => [[...$type, 'color' => '123456',],],], 'types.0.color',],
            'couleur en CSS'     => [['types' => [[...$type, 'color' => 'red;',],],], 'types.0.color',],
            'masqué absent'      => [['types' => [['name' => 'Sortie', 'color' => '#123456',],],], 'types.0.hidden',],
            'masqué en texte'    => [['types' => [[...$type, 'hidden' => 'oui',],],], 'types.0.hidden',],
            'type inconnu'       => [['types' => [[...$type, 'id' => 99999,],],], 'types.0.id',],
            'identifiant géant'  => [['types' => [[...$type, 'id' => '99999999999999999999',],],], 'types.0.id',],
        ];
    }

    public function test_the_same_type_cannot_be_sent_twice(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $types = $this->startingTypes();
        $types[] = $this->type('messe', ['name' => 'Autre messe',]);

        $this->putJson('/api/event-types', ['types' => $types,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['types.5.id' => 'Ce type d\'événement est en double.',]);
    }

    // Écriture : droit « gérer les événements » (le bureau au départ), par le rôle ou par une commission
    public function test_only_the_right_to_manage_events_saves_the_types(): void
    {
        $payload = ['types' => $this->startingTypes(['messe' => ['name' => 'Messe chantée',],]),];

        foreach ([$this->userWithRole(RoleName::Member), User::factory()->create(),] as $user) {
            Sanctum::actingAs($user);

            $this->putJson('/api/event-types', $payload)->assertForbidden();
        }

        $this->assertSame('Messe', EventType::find($this->id('messe'))->name);

        $member = $this->userWithRole(RoleName::Member);
        Role::findByName(RoleName::Member->value, 'web')->givePermissionTo(PermissionName::ManageEvents->value);
        Sanctum::actingAs($member);
        $this->putJson('/api/event-types', $payload)->assertOk();
        $this->assertSame('Messe chantée', EventType::find($this->id('messe'))->name);
    }

    public function test_the_right_is_checked_before_the_payload(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->putJson('/api/event-types', [])->assertForbidden();
    }

    // Sous PostgreSQL, l'enregistrement verrouille tous les types : deux enregistrements passent l'un après l'autre, et le
    // second voit le type ajouté par le premier (liste incomplète : 422)
    public function test_the_types_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->putJson('/api/event-types', ['types' => $this->startingTypes(),])->assertOk();

        $this->assertNotSame([], array_filter($queries, fn (string $sql) => str_contains($sql, 'from "event_types"') && str_contains($sql, 'for update')));
    }

    // ── Aides ───────────────────────────────────────────────────────────────

    private function id(string $code): int
    {
        return EventFactory::typeId(EventTypeCode::from($code));
    }

    /**
     * Un type de départ tel que l'écran le renvoie, avec des changements.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function type(string $code, array $changes = []): array
    {
        $type = EventType::find($this->id($code));

        return ['id' => $type->id, 'name' => $type->name, 'color' => $type->color, 'hidden' => $type->hidden, ...$changes,];
    }

    /**
     * Les cinq types de départ dans leur ordre, avec des changements par code.
     *
     * @param  array<string, array<string, mixed>>  $changes
     * @return list<array<string, mixed>>
     */
    private function startingTypes(array $changes = []): array
    {
        return array_map(
            fn (string $code) => $this->type($code, $changes[$code] ?? []),
            ['repetition', 'messe', 'concert', 'recollection', 'autre',],
        );
    }
}
