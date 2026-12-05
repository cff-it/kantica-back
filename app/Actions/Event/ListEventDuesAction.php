<?php

namespace App\Actions\Event;

use App\DTOs\Event\DuesRowDTO;
use App\DTOs\Event\EventDuesListDTO;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Repositories\EventDuesRepository;
use App\Repositories\EventRepository;
use App\Support\DuesSituation;
use Illuminate\Support\Collection;

// Tableau des cotisations d'un événement (KAN-120), pour le droit « suivre les cotisations » : chaque inscrit (et ses
// invités), ce qu'il doit, ce qu'il a payé, le reste et le trop-perçu, avec ses paiements ; une inscription annulée n'y
// reste que si la personne a des paiements
readonly class ListEventDuesAction
{
    public function __construct(
        private EventRepository $events,
        private EventDuesRepository $dues,
    ) {}

    public function __invoke(int $eventId): EventDuesListDTO
    {
        $event = $this->events->findWithoutRelations($eventId);
        $payments = $this->dues->paymentsOfEvent($event->id)->groupBy('user_id');
        $subscriptions = $this->dues->subscriptionsForDues($event->id, $payments->keys()->map(fn ($id) => (int) $id)->all());

        return new EventDuesListDTO(
            duesAmount: $event->dues_amount,
            rows: $subscriptions
                ->map(function (EventSubscription $subscription) use ($event, $payments) {
                    /** @var Collection<int, EventDuesPayment> $own */
                    $own = $payments->get($subscription->user_id, new Collection());
                    $paid = (int) $own->whereNull('cancelled_at')->sum('amount');

                    return new DuesRowDTO(
                        subscription: $subscription,
                        situation: DuesSituation::of($event, $subscription, (int) $subscription->guests_count, $paid),
                        payments: $own->values(),
                    );
                })
                ->values()
                ->all(),
        );
    }
}
