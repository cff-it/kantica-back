<?php

namespace App\Http\Resources;

use App\Models\EventSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Inscription d'un membre à un événement (KAN-119) : motif, message, invités, dates ; une inscription annulée porte la date et
 * le message de l'annulation. Sur la fiche, celle du compte connecté (`me.subscription`) ; dans la liste du responsable, avec
 * le membre (EventSubscriptionResource).
 *
 * @property EventSubscription $resource
 */
class OwnSubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->resource->id,
            'reason'               => $this->resource->reason?->value,
            'message'              => $this->resource->message,
            'guests'               => SubscriptionGuestResource::collection($this->resource->guests)->resolve($request),
            'subscribed_at'        => $this->resource->subscribed_at->toIso8601String(),
            'cancelled_at'         => $this->resource->cancelled_at?->toIso8601String(),
            'cancellation_message' => $this->resource->cancellation_message,
        ];
    }
}
