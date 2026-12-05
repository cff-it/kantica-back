<?php

namespace App\DTOs\Mass;

// Résultat d'un ajout (KAN-126) : les diapositives de la messe et l'UUID de celle qui vient d'être ajoutée
final readonly class CreatedMassSlideDTO
{
    public function __construct(
        public MassSlideSyncDTO $sync,
        public string $slideUuid,
    ) {}
}
