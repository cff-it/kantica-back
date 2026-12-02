<?php

namespace Tests\Feature\Song;

use App\Actions\Song\CreateMassSettingAction;
use App\DTOs\Song\MassSettingDTO;
use App\Enums\RoleName;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\User;
use App\Repositories\MassSettingRepository;
use App\Repositories\SongRepository;
use Database\Seeders\RoleSeeder;
use Exception;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Messes chantées (KAN-99) : liste par nom pour les trois rôles, avec leurs chants ; fiche d'une messe chantée ; ajout,
// modification et suppression par l'admin. Supprimer une messe chantée laisse ses chants sans groupe (décision du cadrage)
class MassSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // Par nom sans casse ni accents, chacune avec ses chants (par titre) et leur nombre
    public function test_the_mass_settings_come_by_name_with_their_songs(): void
    {
        $boniface = MassSetting::create(['name' => 'Messe de saint Boniface', 'composer' => 'Inconnu',]);
        $angelis = MassSetting::create(['name' => 'Messe des anges',]);
        $ecole = MassSetting::create(['name' => 'Écoute la prière',]);
        $sanctus = Song::create(['title' => 'Sanctus', 'mass_setting_id' => $boniface->id,]);
        $kyrie = Song::create(['title' => 'Kyrie', 'mass_setting_id' => $boniface->id,]);
        Song::create(['title' => 'Gloria',]);
        $this->actingAsRole(RoleName::Member);

        $response = $this->getJson('/api/mass-settings')->assertOk();

        $this->assertSame(['Écoute la prière', 'Messe de saint Boniface', 'Messe des anges',], $response->json('data.*.name'));
        $response->assertJsonPath('data.1', [
            'id'          => $boniface->id,
            'name'        => 'Messe de saint Boniface',
            'composer'    => 'Inconnu',
            'songs_count' => 2,
            'songs'       => [['id' => $kyrie->id, 'title' => 'Kyrie',], ['id' => $sanctus->id, 'title' => 'Sanctus',],],
        ]);
        $response->assertJsonPath('data.2.songs', []);
        $this->assertNotNull($angelis);
        $this->assertNotNull($ecole);
    }

    public function test_a_mass_setting_is_read_with_its_songs(): void
    {
        $setting = MassSetting::create(['name' => 'Messe de saint Boniface',]);
        Song::create(['title' => 'Agnus Dei', 'mass_setting_id' => $setting->id,]);
        $this->actingAsRole(RoleName::Member);

        $this->getJson("/api/mass-settings/{$setting->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Messe de saint Boniface')
            ->assertJsonPath('data.composer', null)
            ->assertJsonPath('data.songs.*.title', ['Agnus Dei',]);
        $this->getJson('/api/mass-settings/999')->assertNotFound();
        $this->getJson('/api/mass-settings/abc')->assertNotFound();
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function readingRoles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
            'admin'      => [RoleName::Admin,],
        ];
    }

    #[DataProvider('readingRoles')]
    public function test_the_three_roles_read_the_mass_settings(RoleName $role): void
    {
        $this->actingAsRole($role);

        $this->getJson('/api/mass-settings')->assertOk();
    }

    public function test_an_account_without_role_a_pending_account_and_a_guest_cannot_read_them(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/mass-settings')->assertForbidden();

        $pending = User::factory()->create(['status' => 'pending',]);
        $pending->assignRole(RoleName::Member->value);
        Sanctum::actingAs($pending);
        $this->getJson('/api/mass-settings')
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/mass-settings')->assertUnauthorized();
    }

    public function test_the_admin_adds_and_modifies_a_mass_setting(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $id = $this->postJson('/api/mass-settings', ['name' => ' Messe de saint Boniface ', 'composer' => '',])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Messe de saint Boniface')
            ->assertJsonPath('data.composer', null)
            ->assertJsonPath('data.songs_count', 0)
            ->json('data.id');

        Song::create(['title' => 'Kyrie', 'mass_setting_id' => $id,]);

        $this->putJson("/api/mass-settings/{$id}", ['name' => 'Messe de saint Boniface (Lambillotte)', 'composer' => 'Louis Lambillotte',])
            ->assertOk()
            ->assertJsonPath('data.name', 'Messe de saint Boniface (Lambillotte)')
            ->assertJsonPath('data.composer', 'Louis Lambillotte')
            ->assertJsonPath('data.songs.*.title', ['Kyrie',]);
    }

    // Suppression (décision du cadrage) : les chants restent au répertoire, sans messe chantée
    public function test_deleting_a_mass_setting_keeps_its_songs_without_group(): void
    {
        $setting = MassSetting::create(['name' => 'Messe de saint Boniface',]);
        $song = Song::create(['title' => 'Kyrie', 'mass_setting_id' => $setting->id,]);
        $this->actingAsRole(RoleName::Admin);

        $this->deleteJson("/api/mass-settings/{$setting->id}")->assertNoContent();

        $this->assertModelMissing($setting);
        $this->assertNull($song->fresh()->mass_setting_id);
    }

    public function test_the_name_is_unique_without_case_or_accents(): void
    {
        $setting = MassSetting::create(['name' => 'Messe de saint Boniface',]);
        $this->actingAsRole(RoleName::Admin);

        foreach (['messe de saint boniface', 'MESSE DE SAINT BONIFACE', 'Messe de saint Bonifacé',] as $name) {
            $this->postJson('/api/mass-settings', ['name' => $name,])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['name' => 'Cette messe chantée existe déjà.',]);
        }

        $this->putJson("/api/mass-settings/{$setting->id}", ['name' => 'messe de saint Boniface',])
            ->assertOk()
            ->assertJsonPath('data.name', 'messe de saint Boniface');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> corps, champ, message
     */
    public static function invalidMassSettings(): array
    {
        return [
            'nom absent'          => [['composer' => 'X',], 'name', 'Le nom de la messe chantée est obligatoire.',],
            'nom vide'            => [['name' => '',], 'name', 'Le nom de la messe chantée est obligatoire.',],
            'nom trop long'       => [['name' => str_repeat('a', 101),], 'name', 'Le nom de la messe chantée ne peut pas dépasser 100 caractères.',],
            'nom en nombre'       => [['name' => 12,], 'name', 'Le nom de la messe chantée doit être un texte.',],
            'compositeur long'    => [['name' => 'Messe', 'composer' => str_repeat('a', 256),], 'composer', 'Le compositeur ne peut pas dépasser 255 caractères.',],
            'compositeur nombre'  => [['name' => 'Messe', 'composer' => 12,], 'composer', 'Le compositeur doit être un texte.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidMassSettings')]
    public function test_invalid_fields_are_refused(array $payload, string $field, string $message): void
    {
        $setting = MassSetting::create(['name' => 'Messe des anges',]);
        $this->actingAsRole(RoleName::Admin);

        $this->postJson('/api/mass-settings', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->putJson("/api/mass-settings/{$setting->id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message,]);
        $this->assertSame(1, MassSetting::count());
    }

    /**
     * @return array<string, array{0: RoleName}>
     */
    public static function otherRoles(): array
    {
        return [
            'membre'     => [RoleName::Member,],
            'secrétaire' => [RoleName::Secretary,],
        ];
    }

    // Seul l'admin écrit, et le 403 passe avant le 404
    #[DataProvider('otherRoles')]
    public function test_only_the_admin_writes_the_mass_settings(RoleName $role): void
    {
        $setting = MassSetting::create(['name' => 'Messe des anges',]);
        $this->actingAsRole($role);

        $this->postJson('/api/mass-settings', ['name' => 'Messe brève',])->assertForbidden();
        $this->putJson("/api/mass-settings/{$setting->id}", ['name' => 'Messe brève',])->assertForbidden();
        $this->putJson('/api/mass-settings/999', ['name' => 'Messe brève',])->assertForbidden();
        $this->deleteJson("/api/mass-settings/{$setting->id}")->assertForbidden();
        $this->deleteJson('/api/mass-settings/999')->assertForbidden();
        $this->assertSame(['Messe des anges',], MassSetting::pluck('name')->all());
    }

    public function test_an_unknown_mass_setting_gives_a_404(): void
    {
        $this->actingAsRole(RoleName::Admin);

        $this->putJson('/api/mass-settings/999', ['name' => 'Messe brève',])->assertNotFound();
        $this->putJson('/api/mass-settings/999', ['name' => '',])->assertNotFound();
        $this->putJson('/api/mass-settings/99999999999999999999', ['name' => 'Messe brève',])->assertNotFound();
        $this->deleteJson('/api/mass-settings/999')->assertNotFound();
    }

    // Filet de l'index unique : un même nom enregistré par une autre requête entre le contrôle et l'écriture donne un 422 ;
    // une autre violation (uuid) est relancée telle quelle
    public function test_the_unique_index_turns_a_race_into_a_validation_error(): void
    {
        $this->actingAsRole(RoleName::Admin);
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "mass_settings_name_unique"');
        $this->partialMock(MassSettingRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
        });

        $this->postJson('/api/mass-settings', ['name' => 'Messe brève',])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Cette messe chantée existe déjà.',]);
    }

    public function test_another_unique_violation_is_not_reported_as_a_taken_name(): void
    {
        $violation = $this->uniqueViolation('ERROR: duplicate key value violates unique constraint "mass_settings_uuid_unique"');
        $this->partialMock(MassSettingRepository::class, function (MockInterface $mock) use ($violation) {
            $mock->shouldReceive('create')->andThrow($violation);
        });

        $this->expectExceptionObject($violation);

        app(CreateMassSettingAction::class)(new MassSettingDTO(id: null, name: 'Messe brève', composer: null));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function uniqueViolationMessages(): array
    {
        return [
            'PostgreSQL, index du nom' => ['ERROR: duplicate key value violates unique constraint "mass_settings_name_unique"', true,],
            'SQLite, colonne du nom'   => ['UNIQUE constraint failed: mass_settings.name', true,],
            'SQLite, uuid'             => ['UNIQUE constraint failed: mass_settings.uuid', false,],
        ];
    }

    #[DataProvider('uniqueViolationMessages')]
    public function test_only_the_name_index_is_recognised_as_a_name_violation(string $message, bool $expected): void
    {
        $this->assertSame($expected, app(MassSettingRepository::class)->isNameViolation($this->uniqueViolation($message)));
    }

    // Une messe chantée supprimée entre la validation d'un chant et son enregistrement : 422 sur `mass_setting_id`
    public function test_a_mass_setting_deleted_before_the_save_is_refused(): void
    {
        $setting = MassSetting::create(['name' => 'Messe brève',]);
        $id = $setting->id;
        $setting->delete();

        try {
            DB::transaction(fn () => app(SongRepository::class)->lockMassSetting($id));
            $this->fail('La messe chantée disparue aurait dû être refusée.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                ['mass_setting_id' => ['La messe chantée choisie vient d\'être supprimée : rechargez le chant.',],],
                $exception->errors(),
            );
        }
    }

    // Sous PostgreSQL, la modification et la suppression verrouillent la messe chantée, et l'enregistrement d'un chant la
    // verrouille en lecture
    public function test_the_mass_settings_are_locked_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Les verrous FOR UPDATE et FOR SHARE n\'existent pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $setting = MassSetting::create(['name' => 'Messe brève',]);
        $this->actingAsRole(RoleName::Admin);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $locked = function (string $lock) use (&$queries): bool {
            $found = array_filter($queries, fn (string $sql) => str_contains($sql, 'from "mass_settings"') && str_contains($sql, $lock));
            $queries = [];

            return $found !== [];
        };

        $this->postJson('/api/songs', [
            'title'           => 'Kyrie',
            'sections'        => [['type' => 'couplet', 'text' => 'Kyrie eleison',],],
            'mass_setting_id' => $setting->id,
        ])->assertCreated();
        $this->assertTrue($locked('for share'));

        $this->putJson("/api/mass-settings/{$setting->id}", ['name' => 'Messe brève',])->assertOk();
        $this->assertTrue($locked('for update'));

        $this->deleteJson("/api/mass-settings/{$setting->id}")->assertNoContent();
        $this->assertTrue($locked('for update'));
    }

    private function actingAsRole(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    private function uniqueViolation(string $message): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('pgsql', 'insert into "mass_settings" ("name") values (?)', [], new Exception($message));
    }
}
