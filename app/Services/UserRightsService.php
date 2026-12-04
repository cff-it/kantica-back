<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Repositories\PermissionRepository;
use WeakMap;

/**
 * Droits d'un compte (KAN-114) : ceux de son rôle, plus ceux de ses commissions ; l'admin les a tous, toujours (décision du
 * cadrage), sans permission enregistrée. Les Policies passent par ici au lieu de nommer des rôles.
 *
 * Les droits d'un compte sont lus en une requête, puis gardés pour cette instance du compte (une réponse qui contrôle un droit
 * par ligne, comme les partitions de chaque chant d'une messe, n'en refait pas une par ligne). Chaque requête HTTP charge son
 * compte à neuf : un droit retiré compte dès la requête suivante. Enregistré en `scoped` (AppServiceProvider) ; `forget()`
 * vide la mémoire quand des droits changent (tableau des droits, membres d'une commission, rôle d'un compte).
 */
class UserRightsService
{
    /** @var WeakMap<User, list<string>> */
    private WeakMap $known;

    public function __construct(private readonly PermissionRepository $permissions)
    {
        $this->known = new WeakMap();
    }

    public function has(User $user, PermissionName $right): bool
    {
        return in_array($right->value, $this->of($user), true);
    }

    /**
     * Noms des droits du compte, dans l'ordre de PermissionName (`rights` de `GET /api/me`).
     *
     * @return list<string>
     */
    public function of(User $user): array
    {
        return $this->known[$user] ??= $this->isAdmin($user)
            ? PermissionName::values()
            : PermissionName::inOrder($this->permissions->namesForUser($user));
    }

    // Après un changement de droits : les comptes déjà lus relisent les leurs au prochain contrôle
    public function forget(): void
    {
        $this->known = new WeakMap();
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
