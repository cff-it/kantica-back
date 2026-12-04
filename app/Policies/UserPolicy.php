<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\UserRightsService;

class UserPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // « Gestion des rôles » (US-25) et routes /api/users : réservées à l'admin
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function view(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->hasRole(RoleName::Admin->value);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function update(User $user, User $model): bool
    {
        return $user->id === $model->id || $user->hasRole(RoleName::Admin->value);
    }

    // Seul l'admin change le rôle d'un compte (US-25) ; appelée avec la classe, sans compte ciblé, pour que le refus
    // 403 passe avant tout 404
    public function assignRole(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    // Validation d'un compte en attente : appelée avec la classe, sans compte ciblé (KAN-113), pour que le refus 403 passe
    // avant tout 404. Droit « gérer les membres » (KAN-114 ; avant, le bureau et l'admin), comme l'export et l'import
    public function validate(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }

    // Export de la liste des membres (PDF / CSV / Excel)
    public function export(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }

    // Import de membres depuis un fichier Excel (KAN-31)
    public function import(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }

    // Pupitre de sa propre fiche : libre tant que le compte est en attente, ensuite réservé aux admins (règle de rôle, gardée
    // telle quelle par KAN-114 : aucun des huit droits ne la couvre). Le type de voix ne se saisit jamais ici (KAN-116).
    // Un compte validé sans fiche peut la saisir une première fois (sinon sa fiche ne pourrait jamais être enregistrée).
    public function updateOwnVoice(User $user): bool
    {
        return $user->status !== UserStatus::Active
            || $user->profile === null
            || $user->hasRole(RoleName::Admin->value);
    }
}
