<?php

namespace App\DTOs\Mass;

use App\Enums\MassSlideStatus;
use App\Models\MassSlide;

// Une diapositive après sa mise à jour (KAN-124) : ce qu'elle attend de la personne (rien, « À mettre à jour » ou « Retirée de
// la messe ») et, pour une diapositive générée dont la source est encore dans la messe, la diapositive du programme qui la
// produit aujourd'hui (« Mettre à jour » en repart)
class MassSlideStateDTO
{
    public function __construct(
        public readonly MassSlide $slide,
        public readonly ?MassSlideStatus $status,
        public readonly ?MassProgramSlideDTO $source,
    ) {}
}
