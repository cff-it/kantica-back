<?php

namespace Tests\Feature\User;

use App\Enums\EventTypeCode;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Commission;
use App\Models\Event;
use App\Models\Song;
use App\Models\User;
use Closure;
use Database\Factories\EventFactory;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

// Droits (KAN-114) : un compte a ceux de son rôle et ceux de ses commissions ; l'admin les a tous. L'application masque, le
// back refuse : chaque droit ouvre ses routes, et seulement elles
class UserRightsTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(VoiceSeeder::class);
        Storage::fake('local');
    }

    /**
     * Une route par droit, et la réponse attendue quand le droit est accordé.
     *
     * @return array<string, array{0: PermissionName, 1: Closure(self): TestResponse, 2: int}>
     */
    public static function rightRoutes(): array
    {
        return [
            'gérer le répertoire' => [
                PermissionName::ManageSongs,
                fn (self $test) => $test->postJson('/api/libretti', ['name' => 'Livret bleu', 'color' => '#3a6fc9',]),
                201,
            ],
            'déposer des partitions' => [
                PermissionName::UploadScores,
                fn (self $test) => $test->post(
                    '/api/songs/'.Song::create(['title' => 'Gloria',])->id.'/scores',
                    ['file' => UploadedFile::fake()->create('Gloria.pdf', 20, 'application/pdf'),],
                    ['Accept' => 'application/json',],
                ),
                201,
            ],
            'modifier les messes' => [
                PermissionName::EditMasses,
                fn (self $test) => $test->postJson('/api/masses', [
                    'date'            => '2026-12-13',
                    'liturgical_name' => '3e dimanche de l\'Avent',
                    'prayer_cycle'    => 'A',
                ]),
                201,
            ],
            'régler les messes' => [
                PermissionName::ConfigureMasses,
                fn (self $test) => $test->patchJson('/api/choir-settings', ['mass_time' => '09:30',]),
                200,
            ],
            'gérer les membres' => [
                PermissionName::ManageMembers,
                fn (self $test) => $test->getJson('/api/members/'.$test->member('Rasoa', 'Vola', null)->uuid),
                200,
            ],
            'gérer les événements' => [
                PermissionName::ManageEvents,
                fn (self $test) => $test->postJson('/api/events', [
                    'event_type_id' => EventFactory::typeId(EventTypeCode::Repetition),
                    'name'          => 'Répétition générale',
                    'date_start'    => '2026-12-10 17:00',
                ]),
                201,
            ],
            'saisir les présences' => [
                PermissionName::RecordAttendances,
                fn (self $test) => $test->getJson('/api/events/attendance-overview'),
                200,
            ],
            'suivre les cotisations' => [
                PermissionName::TrackDues,
                fn (self $test) => $test->getJson('/api/events/'.Event::factory()->create()->uuid.'/payments'),
                200,
            ],
        ];
    }

    // Sans le droit, 403 ; le même compte, entré dans une commission qui a ce droit, passe
    #[DataProvider('rightRoutes')]
    public function test_each_right_opens_its_routes_through_a_commission(PermissionName $right, Closure $call, int $status): void
    {
        $this->roleRights(RoleName::Member, []);
        $member = $this->member('Rakoto', 'Fara', null);
        Sanctum::actingAs($member);
        $call($this)->assertForbidden();

        $this->commission('Commission', [$right,], [$member,]);
        Sanctum::actingAs($member->fresh());
        $call($this)->assertStatus($status);
    }

    // Le même droit, donné au rôle par le tableau des droits, ouvre les mêmes routes à tous les comptes de ce rôle
    #[DataProvider('rightRoutes')]
    public function test_each_right_opens_its_routes_through_the_role(PermissionName $right, Closure $call, int $status): void
    {
        $this->roleRights(RoleName::Member, []);
        $member = $this->member('Rakoto', 'Fara', null);
        Sanctum::actingAs($member);
        $call($this)->assertForbidden();

        $this->roleRights(RoleName::Member, [$right,]);
        Sanctum::actingAs($member->fresh());
        $call($this)->assertStatus($status);
    }

    // Un droit n'ouvre que ses routes : avec tous les autres droits, la route reste fermée
    #[DataProvider('rightRoutes')]
    public function test_the_other_rights_do_not_open_the_route(PermissionName $right, Closure $call, int $status): void
    {
        $this->assertGreaterThan(0, $status);
        $others = array_values(array_filter(PermissionName::cases(), fn (PermissionName $other) => $other !== $right));
        $this->roleRights(RoleName::Member, $others);
        Sanctum::actingAs($this->member('Rakoto', 'Fara', null));

        $call($this)->assertForbidden();
    }

    // L'admin a tous les droits, sans permission enregistrée pour son rôle
    #[DataProvider('rightRoutes')]
    public function test_the_admin_has_every_right(PermissionName $right, Closure $call, int $status): void
    {
        $this->assertSame(0, Role::findByName(RoleName::Admin->value, 'web')->permissions()->count());
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $call($this)->assertStatus($status);
    }

    // Droits de départ (SyncPermissionsAction) : le fonctionnement d'avant KAN-114. Membre : modifier les messes ; Bureau :
    // tout sauf le répertoire et les partitions ; Admin : tout. `rights` de `GET /api/me`, dans l'ordre des droits
    public function test_me_gives_the_rights_of_the_account(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Member));
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', ['edit_masses',]);

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', [
            'edit_masses', 'configure_masses', 'manage_members', 'manage_events', 'record_attendances', 'track_dues',
        ]);

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', PermissionName::values());

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', []);
    }

    // Droits du rôle et des commissions s'additionnent, sans doublon, et se rangent dans l'ordre des droits
    public function test_the_rights_of_the_role_and_of_the_commissions_add_up(): void
    {
        $member = $this->member('Rakoto', 'Fara', null);
        $this->commission('Musique', [PermissionName::UploadScores, PermissionName::EditMasses,], [$member,]);
        $this->commission('Trésorerie', [PermissionName::TrackDues,], [$member,]);
        Sanctum::actingAs($member);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', ['upload_scores', 'edit_masses', 'track_dues',]);
        $this->getJson('/api/events/'.Event::factory()->create()->uuid.'/payments')->assertOk();
        $this->postJson('/api/libretti', ['name' => 'Livret bleu', 'color' => '#3a6fc9',])->assertForbidden();
    }

    // Quitter une commission, ou la voir supprimée, retire ses droits dès la requête suivante (ceux du rôle restent)
    public function test_leaving_or_deleting_a_commission_removes_its_rights(): void
    {
        $member = $this->member('Rakoto', 'Fara', null);
        $music = $this->commission('Musique', [PermissionName::ManageSongs,], [$member,]);
        $treasury = $this->commission('Trésorerie', [PermissionName::TrackDues,], [$member,]);
        $admin = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($member);
        $this->getJson('/api/me')->assertJsonPath('data.rights', ['manage_songs', 'edit_masses', 'track_dues',]);

        Sanctum::actingAs($admin);
        $this->putJson("/api/commissions/{$music->id}/members", ['member_ids' => [],])->assertOk();
        Sanctum::actingAs($member);
        $this->getJson('/api/me')->assertJsonPath('data.rights', ['edit_masses', 'track_dues',]);
        $this->postJson('/api/libretti', ['name' => 'Livret bleu', 'color' => '#3a6fc9',])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/commissions/{$treasury->id}")->assertNoContent();
        Sanctum::actingAs($member);
        $this->getJson('/api/me')->assertJsonPath('data.rights', ['edit_masses',]);
        $this->getJson('/api/events/'.Event::factory()->create()->uuid.'/payments')->assertForbidden();
    }

    // Retirer un droit au rôle le retire à tous ses comptes, dès la requête suivante
    public function test_removing_a_right_from_a_role_takes_effect_at_once(): void
    {
        $bureau = $this->userWithRole(RoleName::Bureau);
        $admin = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($bureau);
        $this->getJson('/api/members')->assertOk();

        Sanctum::actingAs($admin);
        $this->putJson('/api/roles/bureau/rights', ['rights' => ['edit_masses',],])->assertOk();
        Sanctum::actingAs($bureau);
        $this->getJson('/api/members')->assertForbidden();
        $this->getJson('/api/me')->assertJsonPath('data.rights', ['edit_masses',]);
    }

    // Un ancien compte à plusieurs rôles n'a que les droits du plus élevé, celui qu'affichent l'écran des rôles et sa fiche
    // (revue de la PR) : ici le bureau, sans « modifier les messes », que le rôle Membre a
    public function test_an_account_with_several_roles_has_the_rights_of_its_highest_role(): void
    {
        $account = $this->member('Rakoto', 'Fara', null);
        $account->assignRole(RoleName::Bureau->value);
        $this->roleRights(RoleName::Bureau, [PermissionName::ManageMembers,]);
        Sanctum::actingAs($account->fresh());

        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.rights', ['manage_members',]);
        $this->getJson('/api/members')->assertOk();
        $this->postJson('/api/masses', [
            'date'            => '2026-12-13',
            'liturgical_name' => '3e dimanche de l\'Avent',
            'prayer_cycle'    => 'A',
        ])->assertForbidden();
    }

    // Droits des rôles : lus et réglés par l'admin seul. `admin` (tous les droits, toujours) ne se règle pas, un autre nom non
    // plus (404) ; la liste est complète, dans l'ordre des droits, sans doublon ni nom inconnu
    public function test_only_the_admin_reads_and_sets_the_rights_of_the_roles(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson('/api/roles')->assertOk()->assertExactJson(['data' => [
            ['name' => 'admin', 'rights' => PermissionName::values(), 'editable' => false,],
            [
                'name'     => 'bureau',
                'rights'   => ['edit_masses', 'configure_masses', 'manage_members', 'manage_events', 'record_attendances', 'track_dues',],
                'editable' => true,
            ],
            ['name' => 'membre', 'rights' => ['edit_masses',], 'editable' => true,],
        ],]);
        $this->putJson('/api/roles/admin/rights', ['rights' => [],])->assertNotFound();
        $this->putJson('/api/roles/externe/rights', ['rights' => [],])->assertNotFound();
        $this->putJson('/api/roles/membre/rights', ['rights' => ['voler',],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rights.0');
        $this->putJson('/api/roles/membre/rights', ['rights' => ['edit_masses', 'edit_masses',],])->assertUnprocessable();
        $this->putJson('/api/roles/membre/rights', [])->assertUnprocessable()->assertJsonValidationErrors('rights');
        $this->putJson('/api/roles/membre/rights', ['rights' => ['edit_masses', 'upload_scores',],])
            ->assertOk()
            ->assertJsonPath('data.rights', ['upload_scores', 'edit_masses',]);
        $this->putJson('/api/roles/membre/rights', ['rights' => [],])->assertOk()->assertJsonPath('data.rights', []);

        foreach ([RoleName::Bureau, RoleName::Member,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));
            $this->getJson('/api/roles')->assertForbidden();
            $this->putJson('/api/roles/bureau/rights', ['rights' => [],])->assertForbidden();
        }
    }

    // Un rôle changé change les droits du compte dès la requête suivante
    public function test_changing_the_role_of_an_account_changes_its_rights(): void
    {
        $member = $this->member('Rakoto', 'Fara', null);
        $admin = $this->userWithRole(RoleName::Admin);
        Sanctum::actingAs($member);
        $this->getJson('/api/members')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->putJson("/api/users/{$member->uuid}/role", ['role' => 'bureau',])->assertOk();
        Sanctum::actingAs($member->fresh());
        $this->getJson('/api/members')->assertOk();
    }

    // Inscription, pointage et cotisations d'un événement : sans contrôle avant KAN-114, réservés aux droits correspondants
    // jusqu'au lot 8 (décision du cadrage) ; le bureau les garde par ses droits de départ
    public function test_the_routes_that_were_open_now_need_a_right(): void
    {
        $event = Event::factory()->create();
        $other = $this->member('Rasoa', 'Vola', null);
        Sanctum::actingAs($this->member('Rakoto', 'Fara', null));

        $this->postJson("/api/events/{$event->uuid}/subscribe", ['user_id' => $other->id,])->assertForbidden();
        $this->postJson("/api/events/{$event->uuid}/check-in", ['user_id' => $other->id,])->assertForbidden();
        $this->getJson("/api/events/{$event->uuid}/payments")->assertForbidden();
        $this->getJson("/api/events/{$event->uuid}/payments/users")->assertForbidden();
        $this->postJson("/api/events/{$event->uuid}/payments/record", [])->assertForbidden();
        $this->postJson('/api/events/9b2d5b8e-1c3f-4d5a-8e6f-000000000999/subscribe', [])->assertForbidden();
        $this->getJson('/api/events/9b2d5b8e-1c3f-4d5a-8e6f-000000000999/payments')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson("/api/events/{$event->uuid}/payments")->assertOk();
        $this->getJson("/api/events/{$event->uuid}/payments/users")->assertOk();
        $this->assertNotSame(403, $this->postJson("/api/events/{$event->uuid}/subscribe", [])->status());
        $this->assertNotSame(403, $this->postJson("/api/events/{$event->uuid}/check-in", [])->status());
    }

    // Une adresse d'événement qui n'est pas un UUID (KAN-117) donne un 404 sur ces routes, comme sur la saisie des présences ;
    // la fiche d'un événement aussi (revue de la PR de KAN-114 : `/api/events/abc` donnait une 500)
    public function test_the_event_routes_limit_the_identifier(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->getJson('/api/events/abc')->assertNotFound();
        $this->getJson('/api/events/99999999999999999999')->assertNotFound();
        $this->postJson('/api/events/abc/subscribe', [])->assertNotFound();
        $this->postJson('/api/events/99999999999999999999/check-in', [])->assertNotFound();
        $this->getJson('/api/events/abc/payments')->assertNotFound();
    }

    /**
     * Droits qui ouvrent la liste des membres sans les coordonnées : choisir les animateurs d'une messe (KAN-26) et le
     * responsable d'un événement (KAN-117).
     *
     * @return array<string, array{0: PermissionName}>
     */
    public static function memberListRights(): array
    {
        return [
            'régler les messes'    => [PermissionName::ConfigureMasses,],
            'gérer les événements' => [PermissionName::ManageEvents,],
        ];
    }

    // La liste des membres s'ouvre aussi aux droits « régler les messes » (animateurs d'une messe) et « gérer les
    // événements » (responsable d'un événement), sans les coordonnées
    #[DataProvider('memberListRights')]
    public function test_choosing_animators_or_a_manager_opens_the_member_list_without_contacts(PermissionName $right): void
    {
        $vola = $this->member('Rasoa', 'Vola');
        $member = $this->member('Rakoto', 'Fara', 'A');
        $this->roleRights(RoleName::Member, []);
        Sanctum::actingAs($member);
        $this->getJson('/api/members')->assertForbidden();

        $this->commission('Commission', [$right,], [$member,]);
        Sanctum::actingAs($member->fresh());

        $row = $this->getJson('/api/members?search=vola')->assertOk()->json('data.0');
        $this->assertSame($vola->uuid, $row['uuid']);
        $this->assertSame('Vola', $row['first_name']);
        $this->assertArrayNotHasKey('phone', $row);
        $this->assertArrayNotHasKey('contact_mail', $row);
        $this->getJson("/api/members/{$vola->uuid}")->assertForbidden();
        $this->getJson('/api/members/export?format=csv')->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $row = $this->getJson('/api/members?search=vola')->assertOk()->json('data.0');
        $this->assertSame('034 12 345 67', $row['phone']);
        $this->assertArrayHasKey('contact_mail', $row);
    }

    // La fiche d'un membre donne ses commissions, par nom
    public function test_the_member_record_gives_its_commissions(): void
    {
        $vola = $this->member('Rasoa', 'Vola', null);
        $music = $this->commission('Musique', [], [$vola,]);
        $welcome = $this->commission('accueil', [], [$vola,]);
        $this->commission('Liturgie', [], []);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/members/{$vola->uuid}")
            ->assertOk()
            ->assertJsonPath('data.commissions', [
                ['id' => $welcome->id, 'name' => 'accueil',],
                ['id' => $music->id, 'name' => 'Musique',],
            ]);
    }

    // Les droits d'un compte se lisent en une requête, quel que soit le nombre de contrôles d'une réponse (un par chant et par
    // partition d'une messe composée, par ligne de la liste des membres)
    public function test_the_rights_are_read_once_per_request(): void
    {
        $member = $this->member('Rakoto', 'Fara', null);
        $this->commission('Musique', [PermissionName::UploadScores,], [$member,]);
        foreach (range(1, 5) as $index) {
            $this->member('Membre', "Numéro{$index}", 'S');
        }
        $this->commission('Liturgie', [PermissionName::ConfigureMasses,], [$member,]);
        Sanctum::actingAs($member);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/members')->assertOk()->assertJsonCount(6, 'data');
        DB::disableQueryLog();

        $rightsQueries = array_filter(
            DB::getQueryLog(),
            fn (array $query) => str_contains($query['query'], 'role_has_permissions'),
        );
        $this->assertCount(1, $rightsQueries);
    }

    /**
     * @param  list<PermissionName>  $rights
     */
    private function roleRights(RoleName $role, array $rights): void
    {
        Role::findByName($role->value, 'web')->syncPermissions(array_map(fn (PermissionName $right) => $right->value, $rights));
    }

    /**
     * @param  list<PermissionName>  $rights
     * @param  list<User>  $members
     */
    private function commission(string $name, array $rights, array $members): Commission
    {
        $commission = Commission::create(['name' => $name,]);
        $commission->givePermissionTo(array_map(fn (PermissionName $right) => $right->value, $rights));
        $commission->members()->attach(array_map(fn (User $member) => $member->id, $members));

        return $commission;
    }
}
