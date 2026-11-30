<?php

namespace App\DTOs\Mass;

use App\Models\Mass;

// Programme public d'une messe (KAN-11) : la messe et ses parties chantées (celles que le PPTX projette), dans l'ordre
class PublicMassDTO
{
    /**
     * @param  list<MassProgramPartDTO>  $parts
     */
    public function __construct(
        public readonly Mass $mass,
        public readonly array $parts,
    ) {}
}
