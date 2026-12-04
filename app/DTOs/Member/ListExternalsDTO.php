<?php

namespace App\DTOs\Member;

use App\Enums\ExternalType;

// Liste des externes (KAN-115) : recherche par nom, filtre par type, page
class ListExternalsDTO
{
    public function __construct(
        public readonly ?string $search,
        public readonly ?ExternalType $type,
        public readonly int $page,
    ) {}
}
