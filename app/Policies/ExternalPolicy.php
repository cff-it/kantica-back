<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\UserRightsService;

/**
 * Externes de la chorale (KAN-115) : gérés par qui gère les membres (décision du cadrage du lot 7). Depuis KAN-119, tout membre
 * lit la liste, pour y choisir les invités de son inscription, sans le téléphone ni le membre de rattachement (`viewDetails`).
 * Aucune règle par externe : les abilities sont appelées avec la classe (403 avant tout 404).
 */
class ExternalPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,])
            || $this->manages($user);
    }

    // Téléphone et membre de rattachement de chaque externe
    public function viewDetails(User $user): bool
    {
        return $this->manages($user);
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user): bool
    {
        return $this->manages($user);
    }

    public function delete(User $user): bool
    {
        return $this->manages($user);
    }

    private function manages(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }
}
