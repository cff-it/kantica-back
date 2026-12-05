<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventDTO;
use App\Repositories\EventRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;

// « Modifier l'événement » (KAN-117) : l'événement complet. Verrouillé le temps de l'écriture, comme pour la saisie des
// présences et l'annulation ; son lieu l'est en partage, comme à la création. Inscriptions (KAN-119) : gardées telles quelles
// si la requête ne les porte pas ; fermer les inscriptions garde les inscrits
readonly class UpdateEventAction
{
    public function __construct(
        private EventRepository $events,
        private PlaceRepository $places,
    ) {}

    public function __invoke(int $eventId, EventDTO $dto): void
    {
        DB::transaction(function () use ($eventId, $dto) {
            $event = $this->events->findForUpdate($eventId);
            $this->places->lockForEvent($dto->placeId);
            $this->events->update($event, [...$dto->attributes(), ...$dto->subscriptionAttributes(),]);
        });
    }
}
