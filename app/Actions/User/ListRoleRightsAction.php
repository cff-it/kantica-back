<?php

namespace App\Actions\User;

use App\DTOs\User\RoleRightsDTO;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Repositories\PermissionRepository;

// Droits de chaque rôle (KAN-114), dans l'ordre Admin, Bureau, Membre : lignes du tableau des droits. L'admin a tous les droits,
// toujours, et sa ligne ne se règle pas (décision du cadrage)
readonly class ListRoleRightsAction
{
    public function __construct(private PermissionRepository $permissions) {}

    /**
     * @return list<RoleRightsDTO>
     */
    public function __invoke(): array
    {
        $byRole = $this->permissions->namesByRole();

        return array_map(
            fn (RoleName $role) => $role === RoleName::Admin
                ? new RoleRightsDTO($role, PermissionName::values(), false)
                : new RoleRightsDTO($role, PermissionName::inOrder($byRole[$role->value] ?? []), true),
            RoleName::cases(),
        );
    }
}
