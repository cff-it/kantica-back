<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\DTOs\Mass\PlaceMassSlideDTO;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideService;
use App\Support\MassSlideSync;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Diapositive supprimée remise derrière `after` (KAN-126 : « Annuler » une suppression), avec son contenu et ses retouches.
 * Une diapositive générée non retouchée dont la source a quitté la messe ne peut plus revenir (422) : la mise à jour d'après
 * la messe la retirerait aussitôt. Une diapositive déjà retirée pour de bon (corbeille vidée à l'ouverture de l'écran) donne
 * un 404 ; une diapositive qui n'est pas en corbeille est simplement déplacée. Renvoie les diapositives
 */
readonly class RestoreMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideRepository $repository,
    ) {}

    public function __invoke(PlaceMassSlideDTO $dto): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($dto) {
            $sync = $this->slides->synchronize($dto->massId);
            $slide = $this->slides->findWithTrashed($dto->massId, $dto->slideUuid);
            $after = $this->slides->findAfter($sync, $dto->after, $slide);

            if ($slide->trashed()) {
                if (!MassSlideSync::keeps($sync->program, $slide)) {
                    throw ValidationException::withMessages([
                        'slide' => 'Cette diapositive a été retirée de la messe : elle ne peut plus être remise.',
                    ]);
                }

                $this->slides->ensureRoom($sync);
                $this->repository->restore($slide);
            }

            return $this->slides->place($sync, $slide, $after);
        });
    }
}
