<?php

namespace App\Actions\Event;

use App\Repositories\EventRepository;
use Illuminate\Support\Facades\DB;

/**
 * « Annuler l'événement » et « Rétablir l'événement » (KAN-117) : le statut « Annulé » est posé à la main et réversible ;
 * les autres statuts se calculent sur les dates. Un événement annulé garde ses présences, inscriptions et paiements, mais
 * ses présences ne se saisissent plus (RecordAttendancesAction).
 */
readonly class SetEventCancellationAction
{
    public function __construct(private EventRepository $events) {}

    public function __invoke(int $eventId, bool $cancelled): void
    {
        DB::transaction(function () use ($eventId, $cancelled) {
            $this->events->setCancelled($this->events->findForUpdate($eventId), $cancelled, now());
        });
    }
}
