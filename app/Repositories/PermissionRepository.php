<?php

namespace App\Repositories;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Commission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Droits (KAN-114) : permissions Spatie données aux rôles (`role_has_permissions`) et aux commissions
 * (`model_has_permissions`). Ceux d'un compte sont relus en base à chaque appel, sans cache sur le compte : un droit
 * retiré, ou une commission quittée, compte dès la requête suivante. Les permissions elles-mêmes sont lues en base et non
 * dans le cache de Spatie (revue de la PR) : un cache périmé, juste après la création d'un droit, ferait sinon tenter une
 * seconde création (index unique) ou refuser un droit qui existe (500).
 */
class PermissionRepository
{
    // Garde des rôles (SyncRolesAction) et donc des droits
    public const string GUARD = 'web';

    /**
     * Noms des droits d'un compte : ceux de son rôle et ceux de ses commissions, sans doublon. Un ancien compte à plusieurs
     * rôles n'a que les droits du plus élevé, celui qu'affichent l'écran des rôles et sa fiche (revue de la PR).
     *
     * @return list<string>
     */
    public function namesForUser(User $user): array
    {
        return $this->forUser($user)->distinct()->pluck('name')->all();
    }

    /**
     * Noms des droits de chaque rôle, par nom de rôle (rôles qui existent seulement).
     *
     * @return array<string, list<string>>
     */
    public function namesByRole(): array
    {
        return Role::query()
            ->where('guard_name', self::GUARD)
            ->with('permissions')
            ->get()
            ->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->all(),])
            ->all();
    }

    public function findRole(RoleName $role): Role
    {
        return Role::findByName($role->value, self::GUARD);
    }

    // À appeler dans une transaction : deux changements des droits d'un rôle passent l'un après l'autre (`syncPermissions`
    // retire puis ajoute : mêlés, ils ajouteraient deux fois la même ligne)
    public function findRoleForUpdate(RoleName $role): Role
    {
        return Role::query()
            ->where('name', $role->value)
            ->where('guard_name', self::GUARD)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Remplace les droits d'un rôle (noms connus de PermissionName) ; le cache des permissions de Spatie est vidé par
     * `syncPermissions`.
     *
     * @param  list<string>  $names
     */
    public function syncRole(Role $role, array $names): void
    {
        $role->syncPermissions($this->stored($names));
    }

    /**
     * Remplace les droits d'une commission.
     *
     * @param  list<string>  $names
     */
    public function syncCommission(Commission $commission, array $names): void
    {
        $commission->syncPermissions($this->stored($names));
    }

    /**
     * Crée le droit s'il manque. Renvoie la permission et vrai si elle vient d'être créée.
     *
     * @return array{0: Permission, 1: bool}
     */
    public function findOrCreate(PermissionName $right): array
    {
        $permission = Permission::query()->firstOrCreate(['name' => $right->value, 'guard_name' => self::GUARD,]);

        return [$permission, $permission->wasRecentlyCreated,];
    }

    // Vide le cache des permissions de Spatie : à appeler hors transaction, une fois les changements validés
    public function forgetCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function giveToRole(RoleName $role, Permission $permission): void
    {
        $this->findRole($role)->givePermissionTo($permission);
    }

    /**
     * Permissions des noms donnés (noms connus de PermissionName), lues en base.
     *
     * @param  list<string>  $names
     * @return Collection<int, Permission>
     */
    private function stored(array $names): Collection
    {
        $permissions = Permission::query()->where('guard_name', self::GUARD)->whereIn('name', $names)->get();

        foreach ($names as $name) {
            if (!$permissions->contains('name', $name)) {
                throw PermissionDoesNotExist::create($name, self::GUARD);
            }
        }

        return $permissions;
    }

    // Permissions d'un compte : par son rôle (le plus élevé), ou par l'une de ses commissions
    private function forUser(User $user): Builder
    {
        $role = RoleName::highestOf($user->getRoleNames());

        $viaRole = DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->whereIn('roles.name', $role === null ? [] : [$role->value,])
            ->where('roles.guard_name', self::GUARD)
            ->select('role_has_permissions.permission_id');

        $viaCommissions = DB::table('model_has_permissions')
            ->join('commission_user', 'commission_user.commission_id', '=', 'model_has_permissions.model_id')
            ->where('model_has_permissions.model_type', (new Commission())->getMorphClass())
            ->where('commission_user.user_id', $user->id)
            ->select('model_has_permissions.permission_id');

        return DB::table('permissions')
            ->where('guard_name', self::GUARD)
            ->where(fn (Builder $permissions) => $permissions->whereIn('id', $viaRole)->orWhereIn('id', $viaCommissions));
    }
}
