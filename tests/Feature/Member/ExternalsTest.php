<?php

namespace Tests\Feature\Member;

use App\Enums\ExternalType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Commission;
use App\Models\External;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\TestCase;

// Externes de la chorale (KAN-115) : famille d'un membre, invités, musiciens, sans compte, sans mot de passe ni pupitre ;
// `/api/externals`, avec le droit « gérer les membres » ; la fiche d'un membre liste ses externes (décisions du cadrage du lot 7)
class ExternalsTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private const string UNKNOWN_MEMBER = 'Le membre de rattachement n\'existe pas ou ne fait pas partie de la chorale.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
    }

    // ── Liste ───────────────────────────────────────────────────────────

    // Par nom puis prénom, sans tenir compte de la casse ni des accents ; chacun avec son type, son téléphone et son membre de
    // rattachement
    public function test_the_list_is_sorted_by_name_with_the_type_the_phone_and_the_attached_member(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta Miora', 'A');
        $this->external('Rasoanaivo', 'Élie', ExternalType::Family, $hanta, '+261341234567');
        $this->external('andria', null, ExternalType::Musician);
        $this->external('Rasoanaivo', 'Ando', ExternalType::Family, $hanta);
        $this->external('Édouard', 'Paul', ExternalType::Guest);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->getJson('/api/externals')->assertOk();

        $this->assertSame(['andria', 'Édouard', 'Rasoanaivo', 'Rasoanaivo',], $response->json('data.*.last_name'));
        $this->assertSame([null, 'Paul', 'Ando', 'Élie',], $response->json('data.*.first_name'));
        $response->assertJsonPath('data.3', [
            'id'         => External::where('first_name', 'Élie')->value('id'),
            'last_name'  => 'Rasoanaivo',
            'first_name' => 'Élie',
            'type'       => 'family',
            'phone'      => '+261341234567',
            'member'     => [
                'id'         => $hanta->id,
                'uuid'       => $hanta->uuid,
                'first_name' => 'Hanta Miora',
                'last_name'  => 'Rasoanaivo',
            ],
        ])
            ->assertJsonPath('data.0.member', null)
            ->assertJsonPath('data.0.phone', null)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.externals_count', 4);
    }

    public function test_the_list_is_paginated_by_twenty(): void
    {
        foreach (range(1, 21) as $number) {
            $this->external(sprintf('Invité %02d', $number), null, ExternalType::Guest);
        }

        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->getJson('/api/externals')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/externals?page=2')
            ->assertOk()
            ->assertJsonPath('data.*.last_name', ['Invité 21',]);
    }

    // Tous les mots, chacun dans le nom ou le prénom, sans tenir compte de la casse ni des accents
    public function test_the_search_finds_every_word_in_the_name_without_case_or_accents(): void
    {
        $this->external('Rasoanaivo', 'Élie', ExternalType::Family);
        $this->external('Rasoanaivo', 'Ando', ExternalType::Family);
        $this->external('Rakoto', 'Élie', ExternalType::Musician);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson('/api/externals?search='.urlencode('elie RASOA'))
            ->assertOk()
            ->assertJsonPath('data.*.last_name', ['Rasoanaivo',])
            ->assertJsonPath('data.0.first_name', 'Élie')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.externals_count', 3);
        $this->getJson('/api/externals?search='.urlencode('ÉLIE'))
            ->assertJsonPath('data.*.last_name', ['Rakoto', 'Rasoanaivo',]);
        $this->getJson('/api/externals?search=zafy')->assertOk()->assertJsonCount(0, 'data');
    }

    // Le filtre garde un type ; les compteurs portent sur tous les externes, hors recherche et filtre
    public function test_the_type_filter_and_the_counts_of_each_type(): void
    {
        $this->external('Rasoanaivo', 'Élie', ExternalType::Family);
        $this->external('Rakoto', 'Fara', ExternalType::Family);
        $this->external('Andria', null, ExternalType::Musician);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $counts = [
            ['type' => 'family', 'count' => 2,],
            ['type' => 'guest', 'count' => 0,],
            ['type' => 'musician', 'count' => 1,],
        ];

        $this->getJson('/api/externals?type=family')
            ->assertOk()
            ->assertJsonPath('data.*.last_name', ['Rakoto', 'Rasoanaivo',])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.externals_count', 3)
            ->assertJsonPath('meta.type_counts', $counts);
        $this->getJson('/api/externals?type=musician&search=rakoto')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.type_counts', $counts);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function invalidListParameters(): array
    {
        return [
            'type inconnu'          => ['type=membre', 'type', 'Le type doit être Famille, Invité ou Musicien.',],
            'recherche trop longue' => ['search='.str_repeat('a', 101), 'search', 'La recherche ne peut pas dépasser 100 caractères.',],
            'page nulle'            => ['page=0', 'page', 'La page doit être supérieure ou égale à 1.',],
        ];
    }

    #[DataProvider('invalidListParameters')]
    public function test_invalid_list_parameters_are_refused(string $query, string $field, string $message): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/externals?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
    }

    // Trois requêtes (externes, membres de rattachement, leurs prénoms), quel que soit le nombre d'externes
    public function test_the_list_is_read_in_a_constant_number_of_queries(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->external('Andria', null, ExternalType::Musician, $this->member('Rakoto', 'Fara', 'S'));
        $this->getJson('/api/externals')->assertOk();
        $before = $this->countQueries(fn () => $this->getJson('/api/externals')->assertOk());

        foreach (range(1, 10) as $number) {
            $this->external("Rabe {$number}", 'Noro', ExternalType::Family, $this->member("Rabe {$number}", 'Lova', 'B'));
        }

        $this->assertSame($before, $this->countQueries(fn () => $this->getJson('/api/externals')->assertOk()));
    }

    // ── Droits ──────────────────────────────────────────────────────────

    // Qui gère les membres gère les externes : le bureau et l'admin au départ, un membre par une commission ; 403 avant tout
    // 404. Depuis KAN-119, un membre lit la liste (il y choisit ses invités), sans téléphone ni membre de rattachement
    public function test_the_externals_need_the_right_to_manage_members(): void
    {
        $external = $this->external('Andria', null, ExternalType::Musician, $this->member('Rabe', 'Hery', 'B'), '034 00 000 00');

        foreach ([RoleName::Admin, RoleName::Bureau,] as $role) {
            Sanctum::actingAs($this->userWithRole($role));
            $this->getJson('/api/externals')
                ->assertOk()
                ->assertJsonPath('data.0.phone', '034 00 000 00')
                ->assertJsonPath('data.0.member.last_name', 'Rabe');
        }

        $member = $this->member('Rakoto', 'Fara', 'S');
        Sanctum::actingAs($member);
        $this->getJson('/api/externals')
            ->assertOk()
            ->assertExactJson([
                'data'  => [['id' => $external->id, 'last_name' => 'Andria', 'first_name' => null, 'type' => 'musician',],],
                'links' => $this->getJson('/api/externals')->json('links'),
                'meta'  => $this->getJson('/api/externals')->json('meta'),
            ]);
        $this->postJson('/api/externals', ['last_name' => 'Rabe', 'type' => 'guest',])->assertForbidden();
        $this->putJson("/api/externals/{$external->id}", ['last_name' => 'Rabe', 'type' => 'guest',])->assertForbidden();
        $this->deleteJson("/api/externals/{$external->id}")->assertForbidden();
        $this->putJson('/api/externals/999999', ['last_name' => '',])->assertForbidden();
        $this->deleteJson('/api/externals/999999')->assertForbidden();
        $this->assertSame(1, External::count());

        $commission = Commission::create(['name' => 'Secrétariat',]);
        $commission->givePermissionTo(PermissionName::ManageMembers->value);
        $commission->members()->attach($member->id);
        Sanctum::actingAs($member->fresh());

        $this->getJson('/api/externals')->assertOk()->assertJsonPath('data.0.phone', '034 00 000 00');
        $this->postJson('/api/externals', ['last_name' => 'Rabe', 'type' => 'guest',])->assertCreated();
    }

    public function test_a_guest_and_a_pending_account_are_refused(): void
    {
        $this->getJson('/api/externals')->assertUnauthorized();
        $this->postJson('/api/externals', ['last_name' => 'Rabe', 'type' => 'guest',])->assertUnauthorized();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Bureau->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/externals')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    // ── Ajout ───────────────────────────────────────────────────────────

    public function test_an_external_is_added_with_a_name_and_a_type_only(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->postJson('/api/externals', ['last_name' => '  Andria ', 'first_name' => '', 'type' => 'musician',])
            ->assertCreated()
            ->assertJsonPath('data.last_name', 'Andria')
            ->assertJsonPath('data.first_name', null)
            ->assertJsonPath('data.type', 'musician')
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.member', null);

        $this->assertDatabaseHas('externals', [
            'id'         => $response->json('data.id'),
            'last_name'  => 'Andria',
            'first_name' => null,
            'type'       => 'musician',
            'member_id'  => null,
            'phone'      => null,
        ]);
    }

    public function test_an_external_is_added_with_all_its_fields(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->postJson('/api/externals', [
            'last_name'  => 'Rasoanaivo',
            'first_name' => 'Élie',
            'type'       => 'family',
            'member_id'  => (string) $hanta->id,
            'phone'      => '+261341234567 / +33612345678',
        ])
            ->assertCreated()
            ->assertJsonPath('data.first_name', 'Élie')
            ->assertJsonPath('data.phone', '+261341234567 / +33612345678')
            ->assertJsonPath('data.member', [
                'id'         => $hanta->id,
                'uuid'       => $hanta->uuid,
                'first_name' => 'Hanta',
                'last_name'  => 'Rasoanaivo',
            ]);

        $this->assertSame($hanta->id, External::sole()->member_id);
    }

    // Ni compte, ni mot de passe, ni pupitre : ces clés sont ignorées, et aucun compte n'est créé
    public function test_no_account_password_or_pupitre_is_kept(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $accounts = User::count();

        $response = $this->postJson('/api/externals', [
            'last_name'   => 'Rabe',
            'type'        => 'guest',
            'mail'        => 'rabe@example.com',
            'password'    => 'Secret123!',
            'voice_group' => 'T',
        ])->assertCreated();

        $this->assertSame(['id', 'last_name', 'first_name', 'type', 'phone', 'member',], array_keys($response->json('data')));
        $this->assertSame($accounts, User::count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidExternals(): array
    {
        $valid = ['last_name' => 'Rabe', 'type' => 'guest',];

        return [
            'nom manquant'         => [['type' => 'guest',], 'last_name', 'Le nom est obligatoire.',],
            'nom vide'             => [['last_name' => '  ', 'type' => 'guest',], 'last_name', 'Le nom est obligatoire.',],
            'nom en liste'         => [[...$valid, 'last_name' => ['Rabe',],], 'last_name', 'Le nom doit être un texte.',],
            'nom trop long'        => [[...$valid, 'last_name' => str_repeat('a', 101),], 'last_name', 'Le nom ne peut pas dépasser 100 caractères.',],
            'prénom trop long'     => [[...$valid, 'first_name' => str_repeat('a', 101),], 'first_name', 'Le prénom ne peut pas dépasser 100 caractères.',],
            'type manquant'        => [['last_name' => 'Rabe',], 'type', 'Le type est obligatoire.',],
            'type inconnu'         => [[...$valid, 'type' => 'membre',], 'type', 'Le type doit être Famille, Invité ou Musicien.',],
            'type en liste'        => [[...$valid, 'type' => ['guest',],], 'type', 'Le type doit être Famille, Invité ou Musicien.',],
            'membre en texte'      => [[...$valid, 'member_id' => 'abc',], 'member_id', 'Le membre de rattachement doit être désigné par son identifiant, un nombre entier.',],
            'membre nul'           => [[...$valid, 'member_id' => 0,], 'member_id', 'L\'identifiant du membre de rattachement doit être supérieur ou égal à 1.',],
            'membre trop grand'    => [[...$valid, 'member_id' => '9000000000000000000',], 'member_id', 'L\'identifiant du membre de rattachement doit faire 18 chiffres au plus.',],
            'téléphone trop long'  => [[...$valid, 'phone' => str_repeat('1', 31),], 'phone', 'Le téléphone ne peut pas dépasser 30 caractères.',],
            'téléphone en nombre'  => [[...$valid, 'phone' => 261341234567,], 'phone', 'Le téléphone doit être un texte.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidExternals')]
    public function test_an_invalid_external_is_refused(array $payload, string $field, string $message): void
    {
        $external = $this->external('Andria', null, ExternalType::Musician);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/externals', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->putJson("/api/externals/{$external->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame(1, External::count());
        $this->assertSame('Andria', $external->fresh()->last_name);
    }

    // Le membre de rattachement est un membre de la liste de saisie des présences : actif ou en attente, jamais le compte
    // administrateur originel ; rien n'est écrit sinon
    public function test_the_attached_member_must_be_a_member_of_the_choir(): void
    {
        config(['kantica.super_admin.mail' => 'admin@example.com']);
        $original = User::factory()->create(['mail' => 'admin@example.com',]);
        $original->assignRole(RoleName::Admin->value);
        $pending = $this->member('Rabe', 'Noro', null, UserStatus::Pending);
        $external = $this->external('Andria', null, ExternalType::Musician);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        foreach ([999_999, $original->id,] as $memberId) {
            $this->postJson('/api/externals', ['last_name' => 'Rabe', 'type' => 'family', 'member_id' => $memberId,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['member_id' => self::UNKNOWN_MEMBER,]);
            $this->putJson("/api/externals/{$external->id}", ['last_name' => 'Andria', 'type' => 'family', 'member_id' => $memberId,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['member_id' => self::UNKNOWN_MEMBER,]);
        }

        $this->assertSame(1, External::count());
        $this->assertSame(ExternalType::Musician, $external->fresh()->type);

        $this->postJson('/api/externals', ['last_name' => 'Rabe', 'type' => 'family', 'member_id' => $pending->id,])
            ->assertCreated()
            ->assertJsonPath('data.member.id', $pending->id);
    }

    // ── Modification ────────────────────────────────────────────────────

    // Toute la fiche est remplacée : un champ facultatif absent ou vide est effacé
    public function test_an_external_is_replaced_by_its_modification(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta', 'A');
        $fara = $this->member('Rakoto', 'Fara', 'S');
        $external = $this->external('Rasoanaivo', 'Élie', ExternalType::Family, $hanta, '+261341234567');
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson("/api/externals/{$external->id}", [
            'last_name'  => 'Rakoto',
            'first_name' => 'Élise',
            'type'       => 'guest',
            'member_id'  => $fara->id,
            'phone'      => '+33612345678',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $external->id)
            ->assertJsonPath('data.last_name', 'Rakoto')
            ->assertJsonPath('data.first_name', 'Élise')
            ->assertJsonPath('data.type', 'guest')
            ->assertJsonPath('data.phone', '+33612345678')
            ->assertJsonPath('data.member.uuid', $fara->uuid);

        $this->putJson("/api/externals/{$external->id}", ['last_name' => 'Rakoto', 'first_name' => '', 'type' => 'guest',])
            ->assertOk()
            ->assertJsonPath('data.first_name', null)
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.member', null);

        $this->assertDatabaseHas('externals', [
            'id'         => $external->id,
            'first_name' => null,
            'member_id'  => null,
            'phone'      => null,
        ]);
    }

    // L'externe est lu avant la validation : un externe inconnu donne un 404 même avec une fiche invalide ; un identifiant de
    // plus de 18 chiffres ou qui n'est pas un nombre ne passe pas la route
    public function test_an_unknown_external_gives_a_404(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->putJson('/api/externals/999999', ['last_name' => '',])->assertNotFound();
        $this->deleteJson('/api/externals/999999')->assertNotFound();
        $this->putJson('/api/externals/12345678901234567890', ['last_name' => 'Rabe', 'type' => 'guest',])->assertNotFound();
        $this->deleteJson('/api/externals/abc')->assertNotFound();
    }

    // ── Suppression ─────────────────────────────────────────────────────

    public function test_an_external_is_deleted(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta', 'A');
        $elie = $this->external('Rasoanaivo', 'Élie', ExternalType::Family, $hanta);
        $ando = $this->external('Rasoanaivo', 'Ando', ExternalType::Family, $hanta);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->deleteJson("/api/externals/{$elie->id}")->assertNoContent();

        $this->assertModelMissing($elie);
        $this->assertModelExists($ando);
        $this->assertModelExists($hanta);
        $this->deleteJson("/api/externals/{$elie->id}")->assertNotFound();
    }

    // ── Fiche d'un membre ───────────────────────────────────────────────

    // La fiche d'un membre liste les externes qui lui sont rattachés, par nom puis prénom ; pas ceux des autres membres
    public function test_the_member_record_lists_the_attached_externals(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta', 'A');
        $fara = $this->member('Rakoto', 'Fara', 'S');
        $elie = $this->external('Rasoanaivo', 'Élie', ExternalType::Family, $hanta, '+261341234567');
        $this->external('Rakoto', 'Lova', ExternalType::Family, $fara);
        $ando = $this->external('Rasoanaivo', 'ando', ExternalType::Musician, $hanta);
        $this->external('Andria', null, ExternalType::Guest);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->getJson("/api/members/{$hanta->uuid}")
            ->assertOk()
            ->assertJsonPath('data.externals', [
                ['id' => $ando->id, 'last_name' => 'Rasoanaivo', 'first_name' => 'ando', 'type' => 'musician', 'phone' => null,],
                ['id' => $elie->id, 'last_name' => 'Rasoanaivo', 'first_name' => 'Élie', 'type' => 'family', 'phone' => '+261341234567',],
            ]);
        $this->getJson('/api/members/'.$this->member('Zafy', 'Noro', 'T')->uuid)
            ->assertOk()
            ->assertJsonPath('data.externals', []);
    }

    // Le compte d'un membre supprimé : ses externes restent, sans rattachement
    public function test_an_external_stays_without_attachment_when_the_member_account_is_deleted(): void
    {
        $hanta = $this->member('Rasoanaivo', 'Hanta', null);
        $elie = $this->external('Rasoanaivo', 'Élie', ExternalType::Family, $hanta);

        $hanta->delete();

        $this->assertModelExists($elie);
        $this->assertNull($elie->fresh()->member_id);
    }

    // ── Verrous (PostgreSQL) ────────────────────────────────────────────

    // Modification et suppression verrouillent l'externe ; ajout et modification verrouillent en partage le membre de
    // rattachement, dont la suppression attend ainsi que l'externe soit écrit. La modification prend le membre avant l'externe,
    // dans l'ordre de la suppression d'un compte (le compte, puis le rattachement de ses externes)
    public function test_the_external_and_its_member_are_locked(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $hanta = $this->member('Rasoanaivo', 'Hanta', 'A');
        $external = $this->external('Rasoanaivo', 'Élie', ExternalType::Family);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        // Table et verrou de chaque lecture verrouillée, dans l'ordre (« users for share »)
        $locks = function () use (&$queries): array {
            $found = [];
            foreach ($queries as $sql) {
                if (preg_match('/^select .*? from "(\w+)".* for (share|update)$/s', $sql, $match) === 1) {
                    $found[] = "{$match[1]} for {$match[2]}";
                }
            }
            $queries = [];

            return $found;
        };
        $payload = ['last_name' => 'Rasoanaivo', 'first_name' => 'Élie', 'type' => 'family', 'member_id' => $hanta->id,];

        $this->postJson('/api/externals', $payload)->assertCreated();
        $this->assertSame(['users for share',], $locks());
        $this->putJson("/api/externals/{$external->id}", $payload)->assertOk();
        $this->assertSame(['users for share', 'externals for update',], $locks());
        $this->deleteJson("/api/externals/{$external->id}")->assertNoContent();
        $this->assertSame(['externals for update',], $locks());
    }

    // ── Aides ───────────────────────────────────────────────────────────

    private function external(
        string $lastName,
        ?string $firstName,
        ExternalType $type,
        ?User $member = null,
        ?string $phone = null,
    ): External {
        return External::create([
            'last_name'  => $lastName,
            'first_name' => $firstName,
            'type'       => $type,
            'member_id'  => $member?->id,
            'phone'      => $phone,
        ]);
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
