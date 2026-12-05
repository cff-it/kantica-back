<?php

namespace App\Repositories;

use App\Models\Event;
use App\Models\EventDuesPayment;
use App\Models\EventSubscription;
use App\Support\MemberSortKey;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Cotisations des événements (KAN-120, lot 8) : les paiements reçus des inscrits, annulés sans être effacés, et ce qu'il
 * faut pour calculer la situation de chacun (inscription, nombre d'invités).
 */
class EventDuesRepository
{
    // Le membre d'une ligne, comme la liste des inscrits (KAN-119) : prénoms et pupitre
    private const array MEMBER = ['user.firstnames', 'user.profile.voiceGroup', 'user.profile.voice',];

    // Qui a saisi, puis annulé, un paiement : ses prénoms
    private const array AUTHORS = ['recorder.firstnames', 'canceller.firstnames',];

    /**
     * Inscriptions du tableau des cotisations : en cours, ou annulées avec au moins un paiement (même annulé) d'un des
     * membres `$payerIds`, avec le membre et le nombre d'invités (`guests_count`). En cours d'abord, par nom puis prénom
     * du membre, puis annulées, de la plus récente à la plus ancienne.
     *
     * @param  list<int>  $payerIds
     * @return Collection<int, EventSubscription>
     */
    public function subscriptionsForDues(int $eventId, array $payerIds): Collection
    {
        $subscriptions = EventSubscription::query()
            ->where('event_id', $eventId)
            ->where(fn (Builder $query) => $query->whereNull('cancelled_at')->orWhereIn('user_id', $payerIds))
            ->withCount('guests')
            ->with(self::MEMBER)
            ->get();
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
     * Paiements d'un événement, annulés compris, du plus ancien au plus récent (date du paiement, puis ordre de saisie),
     * avec qui les a saisis et annulés.
     *
     * @return Collection<int, EventDuesPayment>
     */
    public function paymentsOfEvent(int $eventId): Collection
    {
        return EventDuesPayment::query()
            ->where('event_id', $eventId)
            ->with(self::AUTHORS)
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get();
    }

    // Ce que le membre a payé pour l'événement : la somme de ses paiements non annulés
    public function paidBy(int $eventId, int $userId): int
    {
        return (int) EventDuesPayment::query()
            ->where('event_id', $eventId)
            ->where('user_id', $userId)
            ->whereNull('cancelled_at')
            ->sum('amount');
    }

    // Vrai si l'événement a des paiements non annulés : sa cotisation ne peut plus être retirée
    public function hasPayments(int $eventId): bool
    {
        return EventDuesPayment::query()->where('event_id', $eventId)->whereNull('cancelled_at')->exists();
    }

    /**
     * @param  array{event_id: int, user_id: int, amount: int, paid_on: string, comment: string|null, recorded_by: int}  $attributes
     */
    public function create(array $attributes): EventDuesPayment
    {
        return EventDuesPayment::create($attributes);
    }

    // Paiement de l'événement, verrouillé jusqu'à la fin de la transaction ; 404 s'il n'existe pas ou s'il est celui d'un
    // autre événement
    public function findForUpdate(int $eventId, int $paymentId): EventDuesPayment
    {
        return EventDuesPayment::query()->where('event_id', $eventId)->lockForUpdate()->findOrFail($paymentId);
    }

    // Annule le paiement : il reste, avec la date et l'auteur de l'annulation
    public function cancel(EventDuesPayment $payment, int $userId, Carbon $now): void
    {
        $payment->cancelled_at = $now;
        $payment->cancelled_by = $userId;
        $payment->save();
    }

    /**
     * Événements de « Mes cotisations » (KAN-120) : ceux, non annulés, qui demandent une cotisation et où le membre a une
     * inscription en cours, et ceux où il a un paiement non annulé (inscription ou événement annulés depuis : trop-perçu).
     * Un événement annulé où il n'a rien payé n'y figure pas : il n'y doit rien et n'a rien à recevoir. Avec le type et le
     * lieu, la somme de ses paiements non annulés (`paid_me`), du plus récent au plus ancien.
     *
     * @return Collection<int, Event>
     */
    public function eventsOfMember(int $userId): Collection
    {
        $notCancelled = fn (Builder $payments) => $payments->where('user_id', $userId)->whereNull('cancelled_at');

        return Event::query()
            ->with(['type', 'place',])
            ->withSum(['duesPayments as paid_me' => $notCancelled,], 'amount')
            ->where(fn (Builder $events) => $events
                ->where(fn (Builder $owing) => $owing
                    ->whereNotNull('dues_amount')
                    ->whereNull('cancelled_at')
                    ->whereHas('subscriptions', fn (Builder $subscriptions) => $subscriptions
                        ->where('user_id', $userId)
                        ->whereNull('cancelled_at')))
                ->orWhereHas('duesPayments', $notCancelled))
            ->orderByDesc('date_start')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Inscriptions du membre aux événements `$eventIds`, avec leur nombre d'invités, par événement.
     *
     * @param  list<int>  $eventIds
     * @return SupportCollection<int, EventSubscription>
     */
    public function subscriptionsOfMember(int $userId, array $eventIds): SupportCollection
    {
        return EventSubscription::query()
            ->where('user_id', $userId)
            ->whereIn('event_id', $eventIds)
            ->withCount('guests')
            ->get()
            ->keyBy('event_id');
    }

    /**
     * Paiements non annulés du membre pour les événements `$eventIds`, du plus ancien au plus récent, par événement.
     *
     * @param  list<int>  $eventIds
     * @return SupportCollection<int, Collection<int, EventDuesPayment>>
     */
    public function paymentsOfMember(int $userId, array $eventIds): SupportCollection
    {
        return EventDuesPayment::query()
            ->where('user_id', $userId)
            ->whereIn('event_id', $eventIds)
            ->whereNull('cancelled_at')
            ->orderBy('paid_on')
            ->orderBy('id')
            ->get()
            ->groupBy('event_id');
    }
}
