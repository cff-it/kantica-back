<?php

namespace App\DTOs\Mass;

// Animateurs d'une messe (KAN-26) : la liste complète des membres qui l'animent (vide : aucun)
class SetMassAnimatorsDTO
{
    /**
     * @param  list<int>  $memberIds
     */
    public function __construct(
        public readonly int $massId,
        public readonly array $memberIds,
    ) {}
}
