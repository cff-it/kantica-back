<?php

namespace App\DTOs\Mass;

// Ordre de chant des sections du cantique d'une partie de messe (KAN-17), dans l'ordre : la liste complète
class SetMassPartSectionOrderDTO
{
    /**
     * @param  list<MassSectionOrderItemDTO>  $items
     */
    public function __construct(
        public readonly int $massId,
        public readonly int $partId,
        public readonly array $items,
    ) {}
}
