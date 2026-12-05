<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventDTO;
use App\Enums\EventTypeCode;
use App\Models\Event;
use App\Repositories\EventRepository;
use App\Repositories\EventTypeRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;

// « Nouvel événement » (KAN-12 ; type, lieu et responsable depuis KAN-117) : l'UUID est généré à la création. Le lieu est
// verrouillé en partage le temps de l'écriture : sa suppression simultanée passe avant (422) ou après (refusée, il sert).
// Inscriptions (KAN-119) : sans choix dans la requête, l'événement en accepte, sauf une répétition (décision du cadrage) ;
// ouvertes tout de suite, closes à son début
readonly class CreateEventAction
{
    public function __construct(
        private EventRepository $events,
        private EventTypeRepository $types,
        private PlaceRepository $places,
    ) {}

    public function __invoke(EventDTO $dto): Event
    {
        $subscriptions = $dto->subscriptionAttributes() ?: [
            'subscriptions_enabled' => $dto->typeId !== $this->types->idForCode(EventTypeCode::Repetition),
        ];

        return DB::transaction(function () use ($dto, $subscriptions) {
            $this->places->lockForEvent($dto->placeId);

            return $this->events->create([...$dto->attributes(), ...$subscriptions,]);
        });
    }
}
