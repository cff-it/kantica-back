<?php

namespace App\Actions\Event;

use App\DTOs\Event\SubscriptionDTO;
use App\Enums\SubscriptionsStatus;
use App\Models\Event;
use App\Models\External;
use App\Repositories\EventRepository;
use App\Repositories\EventSubscriptionRepository;
use App\Repositories\ExternalRepository;
use App\Services\EventHistoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « S'inscrire » et « Modifier mon inscription » (KAN-119), pour le compte connecté, tant que les inscriptions sont ouvertes.
 * Une inscription annulée reprend vie. L'événement est verrouillé le temps de l'écriture : deux inscriptions simultanées (ou
 * une inscription et la fermeture des inscriptions) passent l'une après l'autre, et un externe ne peut pas être invité par
 * deux membres à la fois. Les invités sont verrouillés en partage : un externe supprimé entre-temps donne un 422 plutôt
 * qu'une erreur 500 sur la clé étrangère. Le changement est écrit dans l'historique de l'événement (KAN-123).
 */
readonly class SaveOwnSubscriptionAction
{
    public function __construct(
        private EventRepository $events,
        private EventSubscriptionRepository $subscriptions,
        private ExternalRepository $externals,
        private EventHistoryService $history,
    ) {}

    public function __invoke(SubscriptionDTO $dto): void
    {
        DB::transaction(function () use ($dto) {
            $event = $this->events->findForUpdate($dto->eventId);
            $this->ensureOpen($event);

            $subscription = $this->subscriptions->findForUpdate($event->id, $dto->userId);
            $this->ensureGuestsAvailable($event->id, $dto->guestIds, $subscription?->id);

            $before = $subscription === null ? null : $this->history->subscriptionState($subscription);
            $now = now();
            $this->subscriptions->save($subscription, $dto, $now);
            $this->history->recordSubscriptionSaved($dto, $before, $now);
        });
    }

    private function ensureOpen(Event $event): void
    {
        $message = match ($event->subscriptionsStatus()) {
            SubscriptionsStatus::Open    => null,
            SubscriptionsStatus::None    => 'Cet événement ne prend pas d\'inscriptions.',
            SubscriptionsStatus::Planned => 'Les inscriptions à cet événement ne sont pas encore ouvertes.',
            SubscriptionsStatus::Closed  => $event->cancelled_at !== null
                ? 'Cet événement est annulé : il ne prend plus d\'inscriptions.'
                : 'Les inscriptions à cet événement sont closes.',
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['subscription' => [$message,],]);
        }
    }

    /**
     * @param  list<int>  $guestIds
     */
    private function ensureGuestsAvailable(int $eventId, array $guestIds, ?int $subscriptionId): void
    {
        if (count($this->externals->lockExistingForShare($guestIds)) !== count($guestIds)) {
            throw ValidationException::withMessages([
                'guest_ids' => ['Un invité choisi ne fait plus partie des externes : rechargez la liste.',],
            ]);
        }

        $taken = $this->subscriptions->guestsOfOthers($eventId, $guestIds, $subscriptionId)->first();

        if ($taken instanceof External) {
            $name = trim($taken->first_name.' '.$taken->last_name);

            throw ValidationException::withMessages([
                'guest_ids' => ["{$name} figure déjà parmi les invités d'un autre membre.",],
            ]);
        }
    }
}
