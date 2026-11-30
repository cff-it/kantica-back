<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassSectionOrderItemDTO;
use App\DTOs\Mass\SetMassPartSectionOrderDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use App\Repositories\SongRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ordre de chant du cantique d'une partie de messe (KAN-17) : la liste complète remplace la précédente, dans une
// transaction (cases à cocher, flèches et « Refrain entre les couplets » du front l'envoient à chaque changement). Une même
// section peut revenir plusieurs fois (refrain répété). La liste doit couvrir chaque section du cantique au moins une fois,
// cochée ou non : aucune ne peut disparaître de l'éditeur (une section ajoutée au répertoire après la composition doit donc
// être envoyée ; le front l'ajoute, décochée). Le cantique du répertoire n'est jamais modifié, mais il est verrouillé le temps
// de l'écriture, comme par sa modification. Renvoie la messe composée
readonly class SetMassPartSectionOrderAction
{
    public function __construct(
        private MassRepository $masses,
        private SongRepository $songs,
    ) {}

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

            $songSectionIds = $this->songs->findWithSectionsForUpdate($massSong->song_id)->sections->pluck('id');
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
