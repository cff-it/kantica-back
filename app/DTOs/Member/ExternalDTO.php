<?php

namespace App\DTOs\Member;

use App\Enums\ExternalType;

// Fiche d'un externe (KAN-115), à l'ajout (`id` null) et à la modification
class ExternalDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $lastName,
        public readonly ?string $firstName,
        public readonly ExternalType $type,
        public readonly ?int $memberId,
        public readonly ?string $phone,
    ) {}
}
