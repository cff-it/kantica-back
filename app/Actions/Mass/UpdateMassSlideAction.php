<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSlideSyncDTO;
use App\DTOs\Mass\UpdateMassSlideDTO;
use App\Enums\MassSlideOrigin;
use App\Repositories\MassSlideRepository;
use App\Services\MassSlideImageService;
use App\Services\MassSlideService;
use App\Support\SlideTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125, enregistrement automatique) : ses objets remplacent les
 * précédents. Une diapositive générée devient **retouchée** dès que son contenu diffère de son gabarit : elle n'est alors plus
 * jamais changée sans la personne (KAN-124). Revenue à son gabarit (retouche défaite, « Annuler »), elle n'est plus retouchée
 * et suit de nouveau la messe. Son empreinte ne change pas : une diapositive « À mettre à jour » le reste, une diapositive
 * « Retirée de la messe » (sans gabarit) reste retouchée. Une diapositive ajoutée à la main n'est jamais « retouchée ».
 * Chaque objet image doit citer une image de la messe (KAN-127), contrôlé messe verrouillée. Renvoie les diapositives
 */
readonly class UpdateMassSlideAction
{
    public function __construct(
        private MassSlideService $slides,
        private MassSlideRepository $repository,
        private MassSlideImageService $images,
    ) {}

    public function __invoke(UpdateMassSlideDTO $dto): MassSlideSyncDTO
    {
        return DB::transaction(function () use ($dto) {
            $state = $this->slides->find($this->slides->synchronize($dto->massId), $dto->slideUuid);
            $objects = SlideTemplate::normalize($dto->objects);
            $this->images->ensureAvailable($dto->massId, $objects);
            $generated = $state->source === null ? null : SlideTemplate::objects($state->source);

            if ($generated !== null && SlideTemplate::normalize($generated) === $objects) {
                // Le gabarit tel que la mise à jour d'après la messe l'écrit : rien ne changera à la prochaine
                $this->repository->update($state->slide, ['objects' => $generated, 'retouched' => false,]);
            } else {
                $this->repository->update($state->slide, [
                    'objects'   => $objects,
                    'retouched' => $state->slide->origin === MassSlideOrigin::Generated,
                ]);
            }

            return $this->slides->synchronize($dto->massId);
        });
    }
}
