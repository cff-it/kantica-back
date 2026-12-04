<?php

namespace App\DTOs\User;

// Membres d'une commission (KAN-114) : la liste complète des identifiants de comptes
class SetCommissionMembersDTO
{
    /**
     * @param  list<int>  $memberIds
     */
    public function __construct(
        public readonly int $commissionId,
        public readonly array $memberIds,
    ) {}
}
