<?php

namespace App\Services;

use App\DTOs\Mass\MassSlideStateDTO;
use App\DTOs\Mass\MassSlideSyncDTO;
use App\Models\MassSlide;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideRepository;
use App\Support\MassProgramBuilder;
use App\Support\MassSlideSync;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Diapositives enregistrées d'une messe, mises à jour d'après son programme puis enregistrées (KAN-124, MassSlideSync) ; sans
 * diapositive enregistrée, elles sont générées. À appeler dans une transaction : la messe est verrouillée d'abord (404 si elle
 * n'existe pas), puis son programme est relu, pour que deux mises à jour passent l'une après l'autre.
 */
class MassSlideService
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideRepository $slides,
    ) {}

    public function synchronize(int $massId, bool $purgeTrash = false): MassSlideSyncDTO
    {
        $this->masses->findByIdForUpdate($massId);
        $program = MassProgramBuilder::build($this->masses->findForProgram($massId));
        $sync = MassSlideSync::apply($massId, $program->slides, $this->slides->allOfMass($massId), $purgeTrash);
        $this->slides->save($sync);

        return $sync;
    }

    // Une diapositive de la messe, hors corbeille (UUID comparé en minuscules) ; 404 sinon
    public function find(MassSlideSyncDTO $sync, string $uuid): MassSlideStateDTO
    {
        $uuid = strtolower($uuid);

        foreach ($sync->states as $state) {
            if ($state->slide->uuid === $uuid) {
                return $state;
            }
        }

        throw (new ModelNotFoundException())->setModel(MassSlide::class, [$uuid,]);
    }
}
