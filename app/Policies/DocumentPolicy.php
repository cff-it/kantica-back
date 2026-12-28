<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\UserRightsService;

// Documentation : lecture des documents publiés pour tout membre ; brouillons, écriture et catégories avec le droit « gérer la
// documentation ». Les routes appellent la Policy avec la classe : le refus 403 passe avant tout 404
class DocumentPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    public function manage(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageDocuments);
    }
}
