<?php

namespace App\DTOs\Mass;

use App\Enums\MassPeriod;

// Liste des messes (KAN-21) : onglet (« À venir » ou « Passées ») et page
class ListMassesDTO
{
    public function __construct(
        public readonly MassPeriod $period,
        public readonly int $page,
    ) {}
}
