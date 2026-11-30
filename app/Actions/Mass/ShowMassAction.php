<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;

// Messe composée (KAN-7, KAN-17) : parties dans l'ordre liturgique, cantique de chacune avec ses sections et ses thèmes,
// ordre de chant. Lecture ouverte aux trois rôles (MassPolicy::view, sur la route)
readonly class ShowMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): Mass
    {
        return $this->masses->findWithComposition($massId);
    }
}
