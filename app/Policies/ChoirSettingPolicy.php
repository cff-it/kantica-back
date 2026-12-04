<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\UserRightsService;

// Réglages de la chorale (KAN-106 : heure habituelle des messes). Les routes appellent la Policy avec la classe
class ChoirSettingPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Les trois rôles les lisent : la création d'une messe propose l'heure habituelle
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    // Réglés dans « Réglages des messes » : droit « régler les messes » (KAN-114 ; avant, l'admin et le bureau, KAN-106)
    public function update(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ConfigureMasses);
    }
}
