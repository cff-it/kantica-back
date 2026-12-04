<?php

namespace App\Actions\Event;

use App\Repositories\EventRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suppression d'un événement (KAN-117) : seulement sans présence, inscription ni paiement (sinon 422 : il s'annule). Verrou
 * pris d'abord : une saisie des présences ou un pointage simultanés (même verrou) passent avant ou après.
 */
readonly class DeleteEventAction
{
    public function __construct(private EventRepository $events) {}

    public function __invoke(int $eventId): void
    {
        DB::transaction(function () use ($eventId) {
            $event = $this->events->findForUpdate($eventId);

            if ($this->events->hasRecords($eventId)) {
                throw ValidationException::withMessages([
                    'event' => ['Cet événement a des présences, des inscriptions ou des paiements : annulez-le plutôt.',],
                ]);
            }

            $this->events->delete($event);
        });
    }
}
