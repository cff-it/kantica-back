<?php

namespace App\DTOs\Mass;

use App\Models\MassSlide;

// Diapositives d'une messe mises à jour d'après son programme (KAN-124, MassSlideSync) : celles qui restent, dans leur ordre
// (les nouvelles ne sont pas encore enregistrées), celles à retirer pour de bon, et le programme qui a servi (KAN-126 : une
// diapositive posée à la main s'y compare)
class MassSlideSyncDTO
{
    /**
     * @param  list<MassSlideStateDTO>  $states
     * @param  list<MassSlide>  $purged
     * @param  list<MassProgramSlideDTO>  $program
     */
    public function __construct(
        public readonly array $states,
        public readonly array $purged,
        public readonly array $program,
    ) {}
}
