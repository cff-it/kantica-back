<?php

namespace App\DTOs\User;

use App\Enums\PermissionName;
use App\Enums\RoleName;

// Droits d'un rôle (KAN-114) : le Bureau ou le Membre, la liste complète
class SetRoleRightsDTO
{
    /**
     * @param  list<PermissionName>  $rights
     */
    public function __construct(
        public readonly RoleName $role,
        public readonly array $rights,
    ) {}
}
