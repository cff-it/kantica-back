<?php

namespace App\Actions\Event;

use App\DTOs\Event\MyDuesDTO;
use App\Models\Event;
use App\Repositories\EventDuesRepository;
use App\Support\DuesSituation;
use Illuminate\Support\Collection;

// « Mes cotisations » (KAN-120), pour le compte connecté seulement : chaque événement où il doit une cotisation ou a payé,
// sa situation (dû, payé, reste, trop-perçu) et ses paiements non annulés, du plus récent au plus ancien
readonly class ListMyDuesAction
{
    public function __construct(private EventDuesRepository $dues) {}

    /**
     * @return list<MyDuesDTO>
     */
    public function __invoke(int $userId): array
    {
        $events = $this->dues->eventsOfMember($userId);
        $ids = $events->pluck('id')->all();
        $subscriptions = $this->dues->subscriptionsOfMember($userId, $ids);
        $payments = $this->dues->paymentsOfMember($userId, $ids);

        return $events
            ->map(function (Event $event) use ($subscriptions, $payments) {
                $subscription = $subscriptions->get($event->id);

                return new MyDuesDTO(
                    event: $event,
                    situation: DuesSituation::of(
                        $event,
                        $subscription,
                        (int) ($subscription?->guests_count ?? 0),
                        (int) $event->getAttribute('paid_me'),
                    ),
                    payments: $payments->get($event->id, new Collection())->values(),
                );
            })
            ->values()
            ->all();
    }
}
