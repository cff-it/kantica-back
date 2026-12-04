<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\MassSetting;
use App\Models\User;
use App\Services\UserRightsService;

class MassSettingPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Formulaire d'un chant, filtre du répertoire, fiche : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    public function view(User $user, ?MassSetting $massSetting = null): bool
    {
        return $this->viewAny($user);
    }

    // Ajout, modification et suppression : droit « gérer le répertoire », comme les chants (KAN-114)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function update(User $user, ?MassSetting $massSetting = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function delete(User $user, ?MassSetting $massSetting = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }
}
