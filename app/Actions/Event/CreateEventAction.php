<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventDTO;
use App\Models\Event;
use App\Repositories\EventRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;

// « Nouvel événement » (KAN-12 ; type, lieu et responsable depuis KAN-117) : l'UUID est généré à la création. Le lieu est
// verrouillé en partage le temps de l'écriture : sa suppression simultanée passe avant (422) ou après (refusée, il sert)
readonly class CreateEventAction
{
    public function __construct(
        private EventRepository $events,
        private PlaceRepository $places,
    ) {}

    public function __invoke(EventDTO $dto): Event
    {
        return DB::transaction(function () use ($dto) {
            $this->places->lockForEvent($dto->placeId);

            return $this->events->create($dto->attributes());
        });
    }
}
