<?php

namespace App\DTOs\User;

use App\Enums\RoleName;

// Droits d'un rôle dans le tableau des droits (KAN-114) : ceux de l'admin sont tous les droits, et ne se règlent pas
class RoleRightsDTO
{
    /**
     * @param  list<string>  $rights  noms des droits, dans l'ordre de PermissionName
     */
    public function __construct(
        public readonly RoleName $role,
        public readonly array $rights,
        public readonly bool $editable,
    ) {}
}
