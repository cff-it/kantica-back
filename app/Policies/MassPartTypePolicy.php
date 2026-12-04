<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\UserRightsService;

// Structure des messes de la chorale (KAN-107, éléments `MassPartType`). Les routes appellent la Policy avec la classe
class MassPartTypePolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Les trois rôles la lisent : la modification d'une messe y choisit les éléments à ajouter (KAN-107, second temps)
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    // Réglée dans « Réglages des messes » : droit « régler les messes » (KAN-114 ; avant, l'admin et le bureau)
    public function update(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ConfigureMasses);
    }
}
