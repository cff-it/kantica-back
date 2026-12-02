<?php

namespace App\DTOs\Mass;

// Ordre des éléments d'une messe (KAN-107) : tous ses éléments, une fois chacun, dans l'ordre voulu
final readonly class SetMassPartOrderDTO
{
    /**
     * @param  list<int>  $partIds
     */
    public function __construct(
        public int $massId,
        public array $partIds,
    ) {}
}
