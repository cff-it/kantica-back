<?php

namespace App\DTOs\Mass;

// Diapositive déplacée ou remise de la corbeille (KAN-126), derrière la diapositive `after` (UUID en minuscules ; `null` : au
// début)
final readonly class PlaceMassSlideDTO
{
    public function __construct(
        public int $massId,
        public string $slideUuid,
        public ?string $after,
    ) {}
}
