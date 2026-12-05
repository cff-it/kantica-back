<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventDTO;
use App\Models\Event;
use App\Repositories\EventDuesRepository;
use App\Repositories\EventRepository;
use App\Repositories\PlaceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// « Modifier l'événement » (KAN-117) : l'événement complet. Verrouillé le temps de l'écriture, comme pour la saisie des
// présences et l'annulation ; son lieu l'est en partage, comme à la création. Inscriptions (KAN-119) : gardées telles quelles
// si la requête ne les porte pas ; fermer les inscriptions garde les inscrits. Cotisation (KAN-120) : son montant peut
// changer, mais elle ne se retire pas (ni en la vidant, ni en fermant les inscriptions) tant qu'il reste des paiements non
// annulés ; le verrou de l'événement, que prend aussi l'enregistrement d'un paiement, rend ce contrôle sûr
readonly class UpdateEventAction
{
    public function __construct(
        private EventRepository $events,
        private PlaceRepository $places,
        private EventDuesRepository $dues,
    ) {}

    public function __invoke(int $eventId, EventDTO $dto): void
    {
        DB::transaction(function () use ($eventId, $dto) {
            $event = $this->events->findForUpdate($eventId);
            $attributes = [...$dto->attributes(), ...$dto->subscriptionAttributes(),];
            $this->ensureDuesKeptWithPayments($event, $attributes);
            $this->places->lockForEvent($dto->placeId);
            $this->events->update($event, $attributes);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ensureDuesKeptWithPayments(Event $event, array $attributes): void
    {
        $removesDues = array_key_exists('dues_amount', $attributes)
            && $attributes['dues_amount'] === null
            && $event->dues_amount !== null;

        if ($removesDues && $this->dues->hasPayments($event->id)) {
            throw ValidationException::withMessages([
                'dues_amount' => [
                    'Des paiements sont enregistrés pour cette cotisation : annulez-les avant de retirer la cotisation ou les inscriptions.',
                ],
            ]);
        }
    }
}
