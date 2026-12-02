<?php

namespace App\DTOs\Mass;

use App\Models\Mass;

// Programme public d'une messe (KAN-11) : la messe et, dans leur ordre, ses éléments chantés (ceux que le PPTX projette) et ses
// lectures du jour (KAN-109 : référence et titre)
class PublicMassDTO
{
    /**
     * @param  list<PublicMassPartDTO>  $parts
     */
    public function __construct(
        public readonly Mass $mass,
        public readonly array $parts,
    ) {}
}
