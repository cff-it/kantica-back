<?php

namespace App\Actions\Event;

use App\Models\Event;
use App\Repositories\EventRepository;

// Fiche d'un événement (KAN-118), pour tout membre : la situation du membre `$userId` et le nombre d'inscrits, jamais la
// liste nominative ni les cotisations
readonly class GetEventAction
{
    public function __construct(private EventRepository $events) {}

    public function __invoke(int $eventId, int $userId): Event
    {
        return $this->events->findForDetail($eventId, $userId);
    }
}
