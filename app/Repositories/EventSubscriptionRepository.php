<?php

namespace App\Repositories;

use App\DTOs\Event\SubscriptionDTO;
use App\Models\EventSubscription;
use App\Models\EventSubscriptionGuest;
use App\Models\External;
use App\Support\ExternalSortKey;
use App\Support\MemberSortKey;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Inscriptions aux événements (KAN-119, lot 8) : une par membre et par événement, annulées sans être effacées, avec leurs
 * invités (des externes, une fois par événement au plus).
 */
class EventSubscriptionRepository
{
    // Ce qu'une inscription renvoie : ses invités (prénom et nom), et, pour la liste du responsable, le membre et son pupitre
    private const array MEMBER = ['user.firstnames', 'user.profile.voiceGroup', 'user.profile.voice',];

    // Inscription du membre, verrouillée jusqu'à la fin de la transaction (null s'il ne s'est jamais inscrit)
    public function findForUpdate(int $eventId, int $userId): ?EventSubscription
    {
        return $this->of($eventId, $userId)->lockForUpdate()->first();
    }

    // Inscription du membre et ses invités (fiche de l'événement), null s'il ne s'est jamais inscrit
    public function findWithGuests(int $eventId, int $userId): ?EventSubscription
    {
        $subscription = $this->of($eventId, $userId)->with('guests')->first();
        $this->sortGuests($subscription);

        return $subscription;
    }

    /**
     * Toutes les inscriptions d'un événement (liste du responsable) : en cours d'abord, par nom puis prénom du membre, puis
     * annulées, de la plus récente à la plus ancienne. Quatre requêtes de plus pour les membres, quel que soit leur nombre.
     *
     * @return Collection<int, EventSubscription>
     */
    public function allForEvent(int $eventId): Collection
    {
        $subscriptions = EventSubscription::query()
            ->where('event_id', $eventId)
            ->with(['guests', ...self::MEMBER,])
            ->get();
        $subscriptions->each(fn (EventSubscription $subscription) => $this->sortGuests($subscription));
        [$active, $cancelled] = $subscriptions->partition(fn (EventSubscription $subscription) => $subscription->cancelled_at === null);

        return new Collection([
            ...$active->sortBy(fn (EventSubscription $subscription) => MemberSortKey::of($subscription->user))->values(),
            ...$cancelled->sortBy([
                fn (EventSubscription $a, EventSubscription $b) => $b->cancelled_at <=> $a->cancelled_at,
                fn (EventSubscription $a, EventSubscription $b) => $b->id <=> $a->id,
            ])->values(),
        ]);
    }

    /**
     * Invités de `$externalIds` déjà inscrits à l'événement par un autre membre que l'inscription `$subscriptionId`.
     *
     * @param  list<int>  $externalIds
     * @return Collection<int, External>
     */
    public function guestsOfOthers(int $eventId, array $externalIds, ?int $subscriptionId): Collection
    {
        if ($externalIds === []) {
            return new Collection();
        }

        return External::query()
            ->whereIn('id', $externalIds)
            ->whereHas('subscriptionGuests', fn (Builder $guests) => $guests
                ->where('event_id', $eventId)
                ->when($subscriptionId !== null, fn (Builder $others) => $others->where('event_subscription_id', '!=', $subscriptionId)))
            ->get()
            ->sortBy(fn (External $external) => ExternalSortKey::of($external))
            ->values();
    }

    /**
     * Inscrit le membre, ou modifie son inscription : motif, message et invités remplacés. Une inscription annulée reprend
     * vie, à la date du jour (`$now`). À appeler dans une transaction, l'inscription existante verrouillée.
     */
    public function save(?EventSubscription $subscription, SubscriptionDTO $dto, Carbon $now): EventSubscription
    {
        $subscription ??= new EventSubscription([
            'event_id' => $dto->eventId,
            'user_id'  => $dto->userId,
        ]);

        if (!$subscription->exists || $subscription->cancelled_at !== null) {
            $subscription->subscribed_at = $now;
            $subscription->cancelled_at = null;
            $subscription->cancellation_message = null;
        }

        $subscription->reason = $dto->reason;
        $subscription->message = $dto->message;
        $subscription->save();

        $subscription->guests()->sync(
            collect($dto->guestIds)->mapWithKeys(fn (int $id) => [$id => ['event_id' => $dto->eventId,],])->all(),
        );

        return $subscription;
    }

    /**
     * Invités de l'inscription, lus à neuf, par nom puis prénom (historique, KAN-123).
     *
     * @return Collection<int, External>
     */
    public function guestsOf(EventSubscription $subscription): Collection
    {
        return $subscription->guests()->get()->sortBy(fn (External $external) => ExternalSortKey::of($external))->values();
    }

    /**
     * Inscriptions qui ont l'externe parmi leurs invités, par événement, avec le membre (prénoms) et tous leurs invités par
     * nom puis prénom (historique de la suppression d'un externe, KAN-123). Les invités de toutes ces inscriptions sont lus
     * en une requête, et non une par inscription (revue de la PR).
     *
     * @return Collection<int, EventSubscription>
     */
    public function hostingExternal(int $externalId): Collection
    {
        return EventSubscription::query()
            ->whereHas('guests', fn (Builder $guests) => $guests->where('externals.id', $externalId))
            ->with(['user.firstnames', 'guests',])
            ->orderBy('event_id')
            ->get()
            ->each(fn (EventSubscription $subscription) => $this->sortGuests($subscription));
    }

    /**
     * Événements où l'externe est invité (suppression d'un externe, KAN-123).
     *
     * @return list<int>
     */
    public function eventIdsHostingExternal(int $externalId): array
    {
        return EventSubscriptionGuest::query()
            ->where('external_id', $externalId)
            ->pluck('event_id')
            ->map(intval(...))
            ->all();
    }

    // « Annuler mon inscription » : la ligne reste, avec le message ; ses invités sont libérés (ils ne sont plus attendus)
    public function cancel(EventSubscription $subscription, string $message, Carbon $now): void
    {
        $subscription->cancelled_at = $now;
        $subscription->cancellation_message = $message;
        $subscription->save();
        $subscription->guests()->detach();
    }

    /**
     * Membres inscrits à l'événement, inscriptions en cours seulement (saisie des présences, KAN-121).
     *
     * @return list<int>
     */
    public function activeUserIds(int $eventId): array
    {
        return EventSubscription::query()
            ->where('event_id', $eventId)
            ->whereNull('cancelled_at')
            ->pluck('user_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * Invités de l'événement et le membre qui invite chacun (saisie des présences, KAN-121) : identifiant de l'externe =>
     * identifiant du membre. Une inscription annulée perd ses invités : tous ceux-ci sont attendus.
     *
     * @return array<int, int>
     */
    public function guestHosts(int $eventId): array
    {
        return EventSubscriptionGuest::query()
            ->join('event_subscriptions', 'event_subscriptions.id', '=', 'event_subscription_guests.event_subscription_id')
            ->where('event_subscription_guests.event_id', $eventId)
            ->pluck('event_subscriptions.user_id', 'event_subscription_guests.external_id')
            ->mapWithKeys(fn ($userId, $externalId) => [(int) $externalId => (int) $userId,])
            ->all();
    }

    private function of(int $eventId, int $userId): Builder
    {
        return EventSubscription::query()->where('event_id', $eventId)->where('user_id', $userId);
    }

    // Invités par nom puis prénom, sans casse ni accents
    private function sortGuests(?EventSubscription $subscription): void
    {
        $subscription?->setRelation(
            'guests',
            $subscription->guests->sortBy(fn (External $external) => ExternalSortKey::of($external))->values(),
        );
    }
}
