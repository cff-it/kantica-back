<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\CreatedMassSlideDTO;
use App\DTOs\Mass\CreateMassSlideDTO;
use App\Enums\MassSlideOrigin;
use App\Models\MassSlide;
use App\Services\MassSlideImageService;
use App\Services\MassSlideService;
use App\Support\SlideTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Diapositive ajoutée à la main (KAN-126) : « Nouvelle diapositive » (sans objet : le fond et le logo viennent du gabarit) ou
 * « Dupliquer » (les objets de la diapositive copiée), posée juste derrière `after` (au début sans elle). Une diapositive
 * ajoutée n'est jamais touchée par la mise à jour d'après la messe, ni par sa régénération ; seul « Réinitialiser les
 * diapositives » la retire. 300 diapositives au plus par messe (MassSlideService::MAX_SLIDES). Chaque objet image doit
 * citer une image de la messe (KAN-127). Renvoie les diapositives et l'UUID de la nouvelle
 */
readonly class CreateMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideImageService $images,
    ) {}

    public function __invoke(CreateMassSlideDTO $dto): CreatedMassSlideDTO
    {
        return DB::transaction(function () use ($dto) {
            $sync = $this->slides->synchronize($dto->massId);
            $this->slides->ensureRoom($sync);
            $after = $this->slides->findAfter($sync, $dto->after);
            $objects = SlideTemplate::normalize($dto->objects);
            $this->images->ensureAvailable($dto->massId, $objects);
            $slide = new MassSlide([
                'mass_id' => $dto->massId,
                'origin'  => MassSlideOrigin::Added,
                'objects' => $objects,
            ]);
            $placed = $this->slides->place($sync, $slide, $after);

            return new CreatedMassSlideDTO($placed, $slide->uuid);
        });
    }
}
