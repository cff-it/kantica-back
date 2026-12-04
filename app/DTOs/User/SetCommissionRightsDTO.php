<?php

namespace App\DTOs\User;

use App\Enums\PermissionName;

// Droits d'une commission (KAN-114) : la liste complète
class SetCommissionRightsDTO
{
    /**
     * @param  list<PermissionName>  $rights
     */
    public function __construct(
        public readonly int $commissionId,
        public readonly array $rights,
    ) {}
}
