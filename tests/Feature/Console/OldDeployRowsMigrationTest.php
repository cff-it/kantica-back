<?php

namespace Tests\Feature\Console;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Voice;
use App\Models\VoiceGroup;
use Database\Seeders\RoleSeeder;
use Database\Seeders\VoiceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Réparation de la préprod après l'incident du 5 décembre 2026 : l'`app:deploy` de l'ancien code de `main` y a recréé le
// rôle « secretaire » et les voix S1 à B2 ; la migration les retire, avec les règles de KAN-113 et de KAN-116
class OldDeployRowsMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Base à jour : rôles et droits, pupitres et leurs types de départ
        $this->seed([RoleSeeder::class, VoiceSeeder::class,]);
    }

    // Ce que l'ancien déploiement a laissé sur la préprod (rôle sans compte ni droit, voix sans fiche) disparaît : la base
    // revient à son état d'avant l'incident, droits des rôles compris
    public function test_the_rows_recreated_by_the_old_deploy_are_removed(): void
    {
        $roles = $this->roleNames();
        $rights = $this->roleRights();
        $types = $this->allTypes();
        $this->runOldDeploy();
        $this->assertSame([...$roles, 'secretaire',], $this->roleNames());
        $this->assertCount(count($types) + 8, $this->allTypes());

        $this->migration()->up();

        $this->assertSame($roles, $this->roleNames());
        $this->assertSame($rights, $this->roleRights());
        $this->assertSame($types, $this->allTypes());
    }

    // Une de ces voix qu'une fiche porte reste un type, comme pour KAN-116 ; un type ajouté par l'admin reste, même nommé comme
    // une ancienne voix
    public function test_a_voice_carried_by_a_profile_and_the_other_types_stay(): void
    {
        $this->runOldDeploy();
        $profile = $this->profileWith('A', 'A2');
        $this->addType('S', 'S3');

        $this->migration()->up();

        $this->assertSame(['Léger', 'Lyrique', 'Dramatique', 'S3',], $this->typesOf('S'));
        $this->assertSame(['Mezzo-soprano', 'Alto', 'Contralto', 'A2',], $this->typesOf('A'));
        $this->assertSame(['Léger', 'Lyrique', 'Dramatique',], $this->typesOf('T'));
        $this->assertSame(['Baryton', 'Basse chantante', 'Basse profonde',], $this->typesOf('B'));
        $this->assertSame('A2', $profile->fresh()->voice->name);
    }

    // Un compte qui aurait reçu « secretaire » passe à « bureau », sans doublon ; l'ancien rôle part avec ses permissions
    public function test_accounts_with_the_secretary_role_move_to_bureau(): void
    {
        $this->runOldDeploy();
        $secretaryRole = Role::findByName('secretaire', 'web');
        $secretaryRole->givePermissionTo(PermissionName::ManageSongs->value);
        $secretary = $this->userWithRole('secretaire');
        $both = $this->userWithRole('secretaire');
        $both->assignRole(RoleName::Bureau->value);
        $member = $this->userWithRole(RoleName::Member->value);

        $this->migration()->up();

        $this->assertFalse(Role::query()->where('name', 'secretaire')->exists());
        $this->assertFalse(DB::table('role_has_permissions')->where('role_id', $secretaryRole->id)->exists());
        $this->assertFalse(DB::table('model_has_roles')->where('role_id', $secretaryRole->id)->exists());
        $this->assertSame([RoleName::Bureau->value,], $secretary->fresh()->getRoleNames()->all());
        $this->assertSame([RoleName::Bureau->value,], $both->fresh()->getRoleNames()->all());
        $this->assertSame([RoleName::Member->value,], $member->fresh()->getRoleNames()->all());

        // Le compte a les droits du bureau, sans celui que portait l'ancien rôle
        Sanctum::actingAs($secretary->fresh());
        $me = $this->getJson('/api/me')->assertOk()->assertJsonPath('data.roles', [RoleName::Bureau->value,]);
        $this->assertNotContains(PermissionName::ManageSongs->value, $me->json('data.rights'));
        $this->assertContains(PermissionName::ManageMembers->value, $me->json('data.rights'));
        $this->getJson('/api/members')->assertOk();
    }

    // Sur une base qui n'a pas connu l'incident (poste de développement, base neuve), rien ne change, fiches comprises
    public function test_the_migration_changes_nothing_without_the_incident(): void
    {
        $profile = $this->profileWith('T', 'Lyrique');
        $bureau = $this->userWithRole(RoleName::Bureau->value);
        $roles = $this->roleNames();
        $rights = $this->roleRights();
        $types = $this->allTypes();

        $this->migration()->up();

        $this->assertSame($roles, $this->roleNames());
        $this->assertSame($rights, $this->roleRights());
        $this->assertSame($types, $this->allTypes());
        $this->assertSame('Lyrique', $profile->fresh()->voice->name);
        $this->assertSame([RoleName::Bureau->value,], $bureau->fresh()->getRoleNames()->all());
    }

    // Retour arrière : rien n'est recréé
    public function test_the_rollback_recreates_nothing(): void
    {
        $this->runOldDeploy();
        $migration = $this->migration();
        $migration->up();
        $roles = $this->roleNames();
        $types = $this->allTypes();

        $migration->down();

        $this->assertSame($roles, $this->roleNames());
        $this->assertSame($types, $this->allTypes());
    }

    // Ce que l'`app:deploy` du code de `main` (PR #25) écrit sur une base à jour : `Role::findOrCreate` de ses trois rôles
    // (seul « secretaire » manque), puis `firstOrCreate` des voix S1, S2… de chaque pupitre (les pupitres gardent leur nom)
    private function runOldDeploy(): void
    {
        foreach (['admin', 'secretaire', 'membre',] as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach (VoiceGroup::query()->orderBy('id')->get() as $group) {
            foreach ([1, 2,] as $division) {
                Voice::firstOrCreate(['vocal_group_id' => $group->id, 'name' => $group->abbreviation.$division,]);
            }
        }
    }

    /**
     * @return list<string> les rôles, dans l'ordre de création
     */
    private function roleNames(): array
    {
        return Role::query()->orderBy('id')->pluck('name')->all();
    }

    /**
     * @return list<string> les droits de chaque rôle, « rôle:droit »
     */
    private function roleRights(): array
    {
        return DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->orderBy('roles.name')
            ->orderBy('permissions.name')
            ->get(['roles.name as role', 'permissions.name as permission',])
            ->map(fn (object $row) => $row->role.':'.$row->permission)
            ->all();
    }

    /**
     * @return list<string> tous les types, « pupitre nom », dans l'ordre de création
     */
    private function allTypes(): array
    {
        return DB::table('voices')
            ->join('voice_groups', 'voice_groups.id', '=', 'voices.vocal_group_id')
            ->orderBy('voices.id')
            ->get(['voice_groups.abbreviation', 'voices.name',])
            ->map(fn (object $type) => $type->abbreviation.' '.$type->name)
            ->all();
    }

    /**
     * @return list<string> les types du pupitre, dans l'ordre de création
     */
    private function typesOf(string $voiceGroup): array
    {
        return Voice::where('vocal_group_id', $this->groupId($voiceGroup))->orderBy('id')->pluck('name')->all();
    }

    private function addType(string $voiceGroup, string $name): void
    {
        DB::table('voices')->insert([
            'vocal_group_id' => $this->groupId($voiceGroup),
            'name'           => $name,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    private function profileWith(string $voiceGroup, string $voice): UserProfile
    {
        return UserProfile::create([
            'user_id'        => User::factory()->create()->id,
            'voice_group_id' => $this->groupId($voiceGroup),
            'voice_id'       => Voice::where('vocal_group_id', $this->groupId($voiceGroup))->where('name', $voice)->value('id'),
            'phone'          => '034 12 345 67',
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function groupId(string $voiceGroup): int
    {
        return VoiceGroup::where('abbreviation', $voiceGroup)->value('id');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_05_000100_remove_rows_recreated_by_old_deploy.php');
    }
}
