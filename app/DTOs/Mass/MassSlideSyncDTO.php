<?php

namespace App\DTOs\Mass;

use App\Models\MassSlide;

// Diapositives d'une messe mises à jour d'après son programme (KAN-124, MassSlideSync) : celles qui restent, dans leur ordre
// (les nouvelles ne sont pas encore enregistrées), et celles à retirer pour de bon
class MassSlideSyncDTO
{
    /**
     * @param  list<MassSlideStateDTO>  $states
     * @param  list<MassSlide>  $purged
     */
    public function __construct(
        public readonly array $states,
        public readonly array $purged,
    ) {}
}
