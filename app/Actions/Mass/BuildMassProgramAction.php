<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramDTO;
use App\Repositories\MassRepository;
use App\Support\MassProgramBuilder;

/**
 * Programme d'une messe (KAN-5, US-20 ; KAN-19, US-19) : les parties dans l'ordre liturgique, puis les sections cochées de
 * chaque cantique dans l'ordre de chant (MassProgramBuilder). La prévisualisation (`GET /api/masses/{mass}/program`) et le
 * PPTX (`GET /api/masses/{mass}/pptx`) partent de ce même programme : l'aperçu correspond toujours au fichier. Lecture seule,
 * nombre de requêtes constant (`findForProgram`).
 */
readonly class BuildMassProgramAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): MassProgramDTO
    {
        return MassProgramBuilder::build($this->masses->findForProgram($massId));
    }
}
