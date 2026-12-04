<?php

namespace Tests\Feature\Member;

use App\Actions\Member\CreateVoiceTypeAction;
use App\Actions\Member\UpdateVoiceTypeAction;
use App\DTOs\Member\VoiceTypeDTO;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\VoicePart;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Commission;
use App\Models\User;
use App\Models\Voice;
use App\Models\VoiceGroup;
use App\Repositories\VoiceRepository;
use App\Services\VoiceTypeService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Member\Concerns\BuildsMemberRecords;
use Tests\Feature\Member\Concerns\CreatesMembers;
use Tests\Feature\Member\Concerns\FindsVoiceTypes;
use Tests\TestCase;

// Types de voix de chaque pupitre (KAN-116) : `/api/voice-types`, lecture avec le droit « gérer les membres », ajout, renommage
// et suppression par l'admin seul (décisions du cadrage du lot 7)
class VoiceTypesTest extends TestCase
{
    use BuildsMemberRecords, CreatesMembers, FindsVoiceTypes, RefreshDatabase;

    private const string UNKNOWN_UUID = '00000000-0000-4000-8000-000000000000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
    }

    // ── Lecture ─────────────────────────────────────────────────────────

    public function test_the_types_are_listed_by_pupitre_in_order_with_their_members_count(): void
    {
        $this->member('Rasoanaivo', 'Hanta', 'A')->profile->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);
        $this->member('Rakoto', 'Fara', 'A')->profile->update(['voice_id' => $this->voiceTypeId('A', 'Contralto'),]);
        $this->member('Zafy', 'Lova', 'T')->profile->update(['voice_id' => $this->voiceTypeId('T', 'Lyrique'),]);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $response = $this->getJson('/api/voice-types')->assertOk();

        $this->assertSame(['S', 'A', 'T', 'B',], $response->json('data.*.voice_group'));

        foreach (VoicePart::cases() as $index => $part) {
            $this->assertSame($part->startingTypes(), $response->json("data.{$index}.types.*.name"));
        }

        $response->assertJsonPath('data.1.types.2', [
            'id'            => $this->voiceTypeId('A', 'Contralto'),
            'name'          => 'Contralto',
            'members_count' => 2,
        ]);
        // « Lyrique » du ténor n'est pas celui du soprano
        $response->assertJsonPath('data.2.types.1.members_count', 1)
            ->assertJsonPath('data.0.types.1.members_count', 0);
    }

    // Deux requêtes pour les pupitres et leurs types, quel que soit le nombre de types
    public function test_the_list_is_read_in_a_constant_number_of_queries(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson('/api/voice-types')->assertOk();
        $before = $this->countQueries(fn () => $this->getJson('/api/voice-types')->assertOk());

        foreach (range(1, 10) as $number) {
            Voice::create(['vocal_group_id' => VoiceGroup::where('abbreviation', 'B')->value('id'), 'name' => "Basse {$number}",]);
        }

        $this->assertSame($before, $this->countQueries(fn () => $this->getJson('/api/voice-types')->assertOk()));
    }

    // La fiche d'un membre choisit le type dans ces listes : la lecture suit le droit « gérer les membres »
    public function test_reading_the_types_needs_the_right_to_manage_members(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $this->getJson('/api/voice-types')->assertOk();

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->getJson('/api/voice-types')->assertOk();

        $member = $this->member('Rakoto', 'Fara', 'S');
        Sanctum::actingAs($member);
        $this->getJson('/api/voice-types')->assertForbidden();

        $this->commission([PermissionName::ManageMembers,], $member);
        Sanctum::actingAs($member->fresh());
        $this->getJson('/api/voice-types')->assertOk();
    }

    public function test_a_guest_and_a_pending_account_cannot_read_the_types(): void
    {
        $this->getJson('/api/voice-types')->assertUnauthorized();

        $pending = User::factory()->pending()->create();
        $pending->assignRole(RoleName::Bureau->value);
        Sanctum::actingAs($pending);

        $this->getJson('/api/voice-types')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);
    }

    // ── Droits d'écriture ───────────────────────────────────────────────

    // Ajout, renommage et suppression : l'admin seul, même face à un compte qui a tous les droits ; 403 avant tout 404
    public function test_only_the_admin_manages_the_types(): void
    {
        $bureau = $this->member('Ratsimba', 'Sarah', 'A', role: RoleName::Bureau);
        $this->commission(PermissionName::cases(), $bureau);
        $contralto = $this->voiceTypeId('A', 'Contralto');

        foreach ([$bureau->fresh(), $this->member('Rakoto', 'Fara', 'S'),] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/voice-types', ['voice_group' => 'B', 'name' => 'Basse noble',])->assertForbidden();
            $this->putJson("/api/voice-types/{$contralto}", ['name' => 'Contralto profond',])->assertForbidden();
            $this->deleteJson("/api/voice-types/{$contralto}")->assertForbidden();
            $this->putJson('/api/voice-types/999999', ['name' => '',])->assertForbidden();
            $this->deleteJson('/api/voice-types/999999')->assertForbidden();
        }

        $this->assertSame('Contralto', Voice::find($contralto)->name);
        $this->assertSame(12, Voice::count());
    }

    public function test_a_guest_cannot_manage_the_types(): void
    {
        $this->postJson('/api/voice-types', ['voice_group' => 'B', 'name' => 'Basse noble',])->assertUnauthorized();
        $this->deleteJson('/api/voice-types/'.$this->voiceTypeId('B', 'Baryton'))->assertUnauthorized();
    }

    // ── Ajout ───────────────────────────────────────────────────────────

    public function test_the_admin_adds_a_type_at_the_end_of_the_list_of_its_pupitre(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $response = $this->postJson('/api/voice-types', ['voice_group' => 'T', 'name' => '  Haute-contre ',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Haute-contre')
            ->assertJsonPath('data.members_count', 0);

        $this->assertSame($this->voiceTypeId('T', 'Haute-contre'), $response->json('data.id'));
        $this->getJson('/api/voice-types')
            ->assertJsonPath('data.2.types.*.name', ['Léger', 'Lyrique', 'Dramatique', 'Haute-contre',])
            ->assertJsonPath('data.0.types.*.name', ['Léger', 'Lyrique', 'Dramatique',]);
    }

    // Le nom est unique dans son pupitre, sans tenir compte de la casse ni des accents ; le même nom est permis ailleurs
    public function test_a_name_is_unique_within_its_pupitre_whatever_its_case_and_accents(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        foreach (['leger', ' LÉGER ', 'Léger',] as $name) {
            $this->postJson('/api/voice-types', ['voice_group' => 'S', 'name' => $name,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name' => 'Ce type de voix existe déjà dans ce pupitre.',]);
        }

        $this->postJson('/api/voice-types', ['voice_group' => 'B', 'name' => 'Léger',])->assertCreated();

        // Renommer « Lyrique » en « dramatique » : pris ; en « LYRIQUE », son propre nom : permis
        $lyrique = $this->voiceTypeId('S', 'Lyrique');
        $this->putJson("/api/voice-types/{$lyrique}", ['name' => 'dramatique',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce type de voix existe déjà dans ce pupitre.',]);
        $this->putJson("/api/voice-types/{$lyrique}", ['name' => 'LYRIQUE',])
            ->assertOk()
            ->assertJsonPath('data.name', 'LYRIQUE');
        // Le même nom que celui d'un type du ténor reste permis
        $this->putJson("/api/voice-types/{$lyrique}", ['name' => 'Lyrique',])->assertOk();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidTypes(): array
    {
        return [
            'pupitre manquant' => [['name' => 'Basse noble',], 'voice_group', 'Le pupitre est obligatoire.',],
            'pupitre inconnu'  => [['voice_group' => 'X', 'name' => 'Basse noble',], 'voice_group', 'Le pupitre doit être S, A, T ou B.',],
            'pupitre en liste' => [['voice_group' => ['B',], 'name' => 'Basse noble',], 'voice_group', 'Le pupitre doit être S, A, T ou B.',],
            'nom manquant'     => [['voice_group' => 'B',], 'name', 'Le nom du type de voix est obligatoire.',],
            'nom vide'         => [['voice_group' => 'B', 'name' => '   ',], 'name', 'Le nom du type de voix est obligatoire.',],
            'nom trop long'    => [['voice_group' => 'B', 'name' => str_repeat('a', 51),], 'name', 'Le nom du type de voix ne peut pas dépasser 50 caractères.',],
            'nom en liste'     => [['voice_group' => 'B', 'name' => ['Basse noble',],], 'name', 'Le nom du type de voix doit être un texte.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidTypes')]
    public function test_an_invalid_type_is_refused(array $payload, string $field, string $message): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->postJson('/api/voice-types', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);

        $this->assertSame(12, Voice::count());
    }

    public function test_fifty_characters_are_accepted(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->postJson('/api/voice-types', ['voice_group' => 'B', 'name' => str_repeat('a', 50),])->assertCreated();
    }

    // ── Renommage ───────────────────────────────────────────────────────

    // Les fiches qui portent le type le gardent, sous son nouveau nom
    public function test_the_admin_renames_a_type_and_the_records_keep_it(): void
    {
        $member = $this->member('Andriamihaja', 'Feno', 'S');
        $lyrique = $this->voiceTypeId('S', 'Lyrique');
        $member->profile->update(['voice_id' => $lyrique,]);
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson("/api/voice-types/{$lyrique}", ['name' => 'Soprano lyrique',])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $lyrique, 'name' => 'Soprano lyrique', 'members_count' => 1,],]);

        $this->getJson("/api/members/{$member->uuid}")->assertJsonPath('data.profile.voice', 'Soprano lyrique');
        // Le type du ténor de même nom ne change pas
        $this->assertSame('Lyrique', Voice::find($this->voiceTypeId('T', 'Lyrique'))->name);
    }

    public function test_an_invalid_new_name_is_refused(): void
    {
        $baryton = $this->voiceTypeId('B', 'Baryton');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->putJson("/api/voice-types/{$baryton}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Le nom du type de voix est obligatoire.',]);
        $this->putJson("/api/voice-types/{$baryton}", ['name' => str_repeat('a', 51),])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Le nom du type de voix ne peut pas dépasser 50 caractères.',]);

        $this->assertSame('Baryton', Voice::find($baryton)->name);
    }

    // ── Suppression ─────────────────────────────────────────────────────

    // Les fiches qui portaient le type le perdent ; leur pupitre reste
    public function test_the_admin_deletes_a_type_and_the_records_lose_it(): void
    {
        $member = $this->member('Rakoto', 'Jean', 'B');
        $baryton = $this->voiceTypeId('B', 'Baryton');
        $member->profile->update(['voice_id' => $baryton,]);
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->deleteJson("/api/voice-types/{$baryton}")->assertNoContent();

        $this->assertNull(Voice::find($baryton));
        $this->assertDatabaseHas('user_profiles', [
            'user_id'        => $member->id,
            'voice_group_id' => VoiceGroup::where('abbreviation', 'B')->value('id'),
            'voice_id'       => null,
        ]);
        $this->getJson('/api/voice-types')->assertJsonPath('data.3.types.*.name', ['Basse chantante', 'Basse profonde',]);
    }

    // Un type inconnu donne un 404, même avec un nom invalide (le type est lu avant la validation)
    public function test_an_unknown_type_answers_404(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        foreach (['999999', 'abc', '99999999999999999999',] as $id) {
            $this->putJson("/api/voice-types/{$id}", ['name' => '',])->assertNotFound();
            $this->deleteJson("/api/voice-types/{$id}")->assertNotFound();
        }
    }

    // ── Courses ─────────────────────────────────────────────────────────

    // Filet de l'index unique : un même nom enregistré par une autre requête entre le contrôle et l'écriture donne un 422
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $baryton = $this->voiceTypeId('B', 'Baryton');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "voices_group_name_unique"');
        $this->partialMock(VoiceRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('createType')->andThrow($violation);
            $mock->shouldReceive('renameType')->andThrow($violation);
        });

        $this->postJson('/api/voice-types', ['voice_group' => 'B', 'name' => 'Basse noble',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce type de voix existe déjà dans ce pupitre.',]);
        $this->putJson("/api/voice-types/{$baryton}", ['name' => 'Basse noble',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Ce type de voix existe déjà dans ce pupitre.',]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}> message de la base, violation du nom ?
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom' => ['ERROR: duplicate key value violates unique constraint "voices_group_name_unique"', true,],
            'SQLite, colonnes du nom'  => ['UNIQUE constraint failed: voices.vocal_group_id, voices.name', true,],
            'PostgreSQL, autre index'  => ['ERROR: duplicate key value violates unique constraint "voices_pkey"', false,],
            'SQLite, autre contrainte' => ['UNIQUE constraint failed: users.uuid', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(VoiceRepository::class)->isTypeNameViolation($this->uniqueViolation($message)));
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $baryton = $this->voiceTypeId('B', 'Baryton');
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "voices_pkey"');
        $this->partialMock(VoiceRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('createType')->andThrow($violation);
            $mock->shouldReceive('renameType')->andThrow($violation);
        });

        try {
            app(CreateVoiceTypeAction::class)(new VoiceTypeDTO(id: null, voiceGroup: VoicePart::Bass, name: 'Basse noble'));
            $this->fail('La violation d\'une autre contrainte aurait dû être relancée.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertSame($violation, $exception);
        }

        $this->expectExceptionObject($violation);
        app(UpdateVoiceTypeAction::class)(new VoiceTypeDTO(id: $baryton, voiceGroup: null, name: 'Basse noble'));
    }

    // Un type retiré ou renommé entre la validation d'une fiche et son écriture : 422 sur le champ du type, plutôt qu'une clé
    // étrangère vers une ligne disparue (erreur 500) ; un type gardé par la fiche et retiré entre-temps n'est plus posé
    public function test_a_type_removed_before_a_record_is_saved_is_refused_or_dropped(): void
    {
        $alto = VoiceGroup::where('abbreviation', 'A')->firstOrFail();
        $contralto = $this->voiceTypeId('A', 'Contralto');
        $mezzo = $this->voiceTypeId('A', 'Mezzo-soprano');
        Voice::whereKey($contralto)->delete();
        $types = app(VoiceTypeService::class);

        foreach (['voice', 'type',] as $field) {
            try {
                DB::transaction(fn () => $types->chosen($alto, 'Contralto', $field));
                $this->fail('Le type disparu aurait dû être refusé.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    [$field => ['Ce type de voix vient d\'être retiré ou renommé : rechargez la fiche.',],],
                    $exception->errors(),
                );
            }
        }

        $this->assertSame($mezzo, DB::transaction(fn () => $types->chosen($alto, 'Mezzo-soprano')));
        $this->assertNull($types->chosen($alto, null));
        $this->assertNull(DB::transaction(fn () => $types->kept($contralto)));
        $this->assertSame($mezzo, DB::transaction(fn () => $types->kept($mezzo)));
        $this->assertNull($types->kept(null));
    }

    // Sous PostgreSQL : renommage et suppression verrouillent le type ; une fiche qui le reçoit le verrouille en partage
    public function test_the_types_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        Mail::fake();
        $member = $this->member('Rasoanaivo', 'Hanta', 'A');
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $locked = function (string $lock) use (&$queries): bool {
            $found = array_filter($queries, fn (string $sql) => str_contains($sql, 'from "voices"') && str_contains($sql, $lock));
            $queries = [];

            return $found !== [];
        };

        $this->putJson('/api/voice-types/'.$this->voiceTypeId('S', 'Léger'), ['name' => 'Soprano léger',])->assertOk();
        $this->assertTrue($locked('for update'));
        $this->deleteJson('/api/voice-types/'.$this->voiceTypeId('S', 'Dramatique'))->assertNoContent();
        $this->assertTrue($locked('for update'));

        $this->putJson("/api/members/{$member->uuid}/voice", ['voice' => 'A', 'type' => 'Contralto',])->assertOk();
        $this->assertTrue($locked('for share'));
        $this->putJson("/api/members/{$member->uuid}", $this->recordPayload())->assertOk();
        $this->assertTrue($locked('for share'));
        // Sans clé `voice`, même pupitre : le type gardé est relu en partage
        $this->putJson("/api/members/{$member->uuid}", array_diff_key($this->recordPayload(), ['voice' => true,]))->assertOk();
        $this->assertTrue($locked('for share'));
        $this->postJson('/api/members', $this->recordPayload(['mail' => 'nouveau@example.com',]))->assertCreated();
        $this->assertTrue($locked('for share'));
    }

    // ── Aides ───────────────────────────────────────────────────────────

    /**
     * @param  list<PermissionName>  $rights
     */
    private function commission(array $rights, User $member): void
    {
        $commission = Commission::create(['name' => 'Secrétariat',]);
        $commission->givePermissionTo(array_map(fn (PermissionName $right) => $right->value, $rights));
        $commission->members()->attach($member->id);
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

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "voices" ("name") values (?)', [], new Exception($message));
    }
}
