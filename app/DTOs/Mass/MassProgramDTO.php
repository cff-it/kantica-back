<?php

namespace App\DTOs\Mass;

use App\Models\Mass;

// Programme d'une messe (KAN-5, KAN-19) : ses parties dans l'ordre liturgique, puis les diapositives dans l'ordre de
// projection. La prévisualisation et le PPTX lisent ce même programme : l'aperçu correspond toujours au fichier
class MassProgramDTO
{
    /**
     * @param  list<MassProgramPartDTO>  $parts
     * @param  list<MassProgramSlideDTO>  $slides
     */
    public function __construct(
        public readonly Mass $mass,
        public readonly array $parts,
        public readonly array $slides,
    ) {}
}
