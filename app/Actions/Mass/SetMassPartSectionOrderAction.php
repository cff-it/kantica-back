<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSectionOrderItemDTO;
use App\DTOs\Mass\SetMassPartSectionOrderDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ordre de chant du cantique d'une partie de messe (KAN-17) : la liste complète remplace la précédente, dans une
// transaction (cases à cocher, flèches et « Refrain entre les couplets » du front l'envoient à chaque changement). Une même
// section peut revenir plusieurs fois (refrain répété). La liste doit couvrir chaque section du cantique au moins une fois,
// cochée ou non : aucune ne peut disparaître de l'éditeur. Le cantique du répertoire n'est jamais modifié. Renvoie la messe
// composée
readonly class SetMassPartSectionOrderAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(SetMassPartSectionOrderDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $part = $this->masses->findPartOfMassForUpdate($dto->massId, $dto->partId);
            $massSong = $this->masses->findPartSong($part);

            if ($massSong === null) {
                throw ValidationException::withMessages([
                    'items' => 'Aucun cantique n\'est associé à cette partie.',
                ]);
            }

            $songSectionIds = $massSong->song->sections->pluck('id');
            $orderSectionIds = collect($dto->items)->map(fn (MassSectionOrderItemDTO $item) => $item->sectionId);

            if ($orderSectionIds->diff($songSectionIds)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Une section de l\'ordre n\'appartient pas au cantique de cette partie.',
                ]);
            }

            if ($songSectionIds->diff($orderSectionIds)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Chaque section du cantique doit figurer dans l\'ordre, cochée ou non.',
                ]);
            }

            $this->masses->replaceSectionOrder($massSong, $dto->items);
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
