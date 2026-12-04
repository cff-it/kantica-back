<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\SongCategory;
use App\Models\User;
use App\Services\UserRightsService;

class SongCategoryPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Formulaire d'un chant, filtres et pastilles du répertoire : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    // Ajout, modification et suppression : droit « gérer le répertoire », comme les chants (KAN-114)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function update(User $user, ?SongCategory $category = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function delete(User $user, ?SongCategory $category = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }
}
