<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Libretto;
use App\Models\User;
use App\Services\UserRightsService;

class LibrettoPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Formulaire d'un chant, choix d'un livret au-dessus du répertoire : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    // Ajout, modification et suppression : droit « gérer le répertoire », comme les chants et les catégories (KAN-114)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function update(User $user, ?Libretto $libretto = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function delete(User $user, ?Libretto $libretto = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }
}
