<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventSubscriptionListDTO;
use App\Models\EventSubscription;
use App\Repositories\EventSubscriptionRepository;

// Liste des inscrits d'un événement (KAN-119), pour son responsable et le droit « gérer les événements » : inscriptions en
// cours (message, motif, invités), puis annulations avec leur message
readonly class ListEventSubscriptionsAction
{
    public function __construct(private EventSubscriptionRepository $subscriptions) {}

    public function __invoke(int $eventId): EventSubscriptionListDTO
    {
        $all = $this->subscriptions->allForEvent($eventId);
        $active = $all->filter(fn (EventSubscription $subscription) => $subscription->cancelled_at === null);

        return new EventSubscriptionListDTO(
            subscriptions: $all,
            subscriptionsCount: $active->count(),
            guestsCount: $active->sum(fn (EventSubscription $subscription) => $subscription->guests->count()),
            cancelledCount: $all->count() - $active->count(),
        );
    }
}
