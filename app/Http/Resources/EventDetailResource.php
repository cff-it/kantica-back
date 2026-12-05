<?php

namespace App\Http\Resources;

use App\Enums\EventStatus;
use App\Enums\SubscriptionsStatus;
use App\Models\Event;
use App\Models\EventSubscription;
use App\Support\ChoirTime;
use App\Support\DuesSituation;
use Illuminate\Http\Request;

/**
 * Fiche d'un événement (KAN-118), pour tout membre : la ligne de la liste, le responsable, les inscriptions (KAN-119 : réglage
 * de l'événement, nombre d'inscrits et de leurs invités, l'inscription du compte connecté dans `me.subscription`), la
 * cotisation (KAN-120 : `dues_amount`, montant par personne en ariary, et la situation du compte connecté dans `me.dues`)
 * et ce que le compte connecté peut faire (`can`). Jamais la liste nominative des inscrits ni les cotisations des autres,
 * réservées (KAN-119, KAN-120). Dates des inscriptions telles que saisies : sans date de clôture, elles ferment au début de
 * l'événement. `can.delete` suppose l'événement sans présence, inscription (même annulée) ni paiement (même annulé) ;
 * `can.record_attendances`, un événement non annulé dont le jour est arrivé (règle du jour J) ; `can.subscribe`, des
 * inscriptions ouvertes ; `can.cancel_subscription`, une inscription en cours et un événement à venir ; `can.track_dues`,
 * le droit « suivre les cotisations » et un événement qui demande une cotisation ; `can.view_history`, l'historique des
 * modifications (KAN-123 : le responsable et le droit « gérer les événements »).
 *
 * @mixin Event
 */
class EventDetailResource extends EventResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManage = $user?->can('update', $this->resource) ?? false;
        $subscription = $this->mySubscription();

        return [
            ...parent::toArray($request),
            'manager'                => $this->manager === null ? null : [
                'id'         => $this->manager->id,
                'uuid'       => $this->manager->uuid,
                'first_name' => $this->manager->firstnames->isEmpty()
                    ? null
                    : $this->manager->firstnames->pluck('first_name')->implode(' '),
                'last_name'  => $this->manager->last_name,
            ],
            'subscriptions_enabled'  => $this->subscriptions_enabled,
            'subscriptions_open_at'  => $this->subscriptions_open_at?->toIso8601String(),
            'subscriptions_close_at' => $this->subscriptions_close_at?->toIso8601String(),
            'dues_amount'            => $this->dues_amount,
            'subscriptions_count'    => (int) $this->subscriptions_count,
            'guests_count'           => (int) $this->subscription_guests_count,
            'attendances_recorded'   => $this->attendances_recorded_at !== null,
            'can'                    => [
                'update'              => $canManage,
                'cancel'              => $canManage,
                'delete'              => ($user?->can('delete', $this->resource) ?? false) && !$this->hasRecords(),
                'record_attendances'  => ($user?->can('manageAttendances', Event::class) ?? false)
                    && $this->cancelled_at === null
                    && !$this->date_start->greaterThan(ChoirTime::endOfToday()),
                'subscribe'           => ($user?->can('subscribe', Event::class) ?? false)
                    && $this->subscriptionsStatus() === SubscriptionsStatus::Open,
                'cancel_subscription' => $subscription !== null
                    && $subscription->cancelled_at === null
                    && $this->status() === EventStatus::Upcoming,
                'view_subscriptions'  => $user?->can('viewSubscriptions', $this->resource) ?? false,
                'track_dues'          => ($user?->can('trackDues', Event::class) ?? false) && $this->dues_amount !== null,
                'view_history'        => $user?->can('viewHistory', $this->resource) ?? false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function me(): array
    {
        $subscription = $this->mySubscription();

        return [
            ...parent::me(),
            'subscription' => $subscription === null ? null : OwnSubscriptionResource::make($subscription),
            'dues'         => $this->myDues($subscription),
        ];
    }

    /**
     * Cotisation du compte connecté (KAN-120) : ce qu'il doit (lui et ses invités), a payé, lui reste à payer et le
     * trop-perçu ; null s'il ne doit rien et n'a rien payé (pas de cotisation, pas inscrit, événement annulé).
     *
     * @return array{due: int, paid: int, remaining: int, overpaid: int}|null
     */
    private function myDues(?EventSubscription $subscription): ?array
    {
        $situation = DuesSituation::of(
            $this->resource,
            $subscription,
            $subscription?->guests->count() ?? 0,
            (int) $this->resource->getAttribute('paid_me'),
        );

        return $situation->due === 0 && $situation->paid === 0 ? null : $situation->toArray();
    }

    // Inscription du compte connecté, même annulée (null s'il ne s'est jamais inscrit), posée par `GetEventAction`
    private function mySubscription(): ?EventSubscription
    {
        return $this->resource->relationLoaded('mySubscription') ? $this->resource->getRelation('mySubscription') : null;
    }

    private function hasRecords(): bool
    {
        return (bool) $this->resource->getAttribute('has_checks')
            || (bool) $this->resource->getAttribute('has_external_checks')
            || (bool) $this->resource->getAttribute('has_subscriptions')
            || (bool) $this->resource->getAttribute('has_payments');
    }
}
