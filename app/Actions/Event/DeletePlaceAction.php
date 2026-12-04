<?php

namespace App\Actions\Event;

use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Suppression d'un lieu (KAN-117) : seulement s'il ne sert à aucun événement (sinon 422). Le lieu est verrouillé d'abord :
// un événement qui s'y rattache en même temps attend la fin de la suppression
readonly class DeletePlaceAction
{
    public function __construct(private PlaceRepository $places) {}

    public function __invoke(int $placeId): void
    {
        DB::transaction(function () use ($placeId) {
            $place = $this->places->findForUpdate($placeId);

            if ($this->places->isUsed($placeId)) {
                throw ValidationException::withMessages([
                    'place' => ['Ce lieu sert à des événements : il ne se supprime pas.',],
                ]);
            }

            $this->places->delete($place);
        });
    }
}
