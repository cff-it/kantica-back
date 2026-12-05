<?php

namespace App\Actions\Event;

use App\Models\Event;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;

// Fiche d'un événement (KAN-118), pour tout membre : la situation du membre `$userId` (présence ; inscription et invités,
// KAN-119) et le nombre d'inscrits, jamais la liste nominative ni les cotisations
readonly class GetEventAction
{
    public function __construct(
        private EventRepository $events,
        private EventSubscriptionRepository $subscriptions,
    ) {}

    public function __invoke(int $eventId, int $userId): Event
    {
        $event = $this->events->findForDetail($eventId, $userId);

        return $event->setRelation('mySubscription', $this->subscriptions->findWithGuests($event->id, $userId));
    }
}
