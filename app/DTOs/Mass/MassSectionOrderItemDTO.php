<?php

namespace App\DTOs\Mass;

// Élément de l'ordre de chant (KAN-17) : une section du cantique, cochée (chantée) ou non
class MassSectionOrderItemDTO
{
    public function __construct(
        public readonly int $sectionId,
        public readonly bool $selected,
    ) {}
}
