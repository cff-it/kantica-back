<?php

namespace App\Http\Resources;

use App\DTOs\Event\DuesRowDTO;
use Illuminate\Http\Request;

/**
 * Une ligne du tableau des cotisations d'un événement (KAN-120) : le membre (identité, surnom et pupitre, comme la liste
 * des inscrits), son inscription (en cours ou annulée, nombre d'invités), sa situation en ariary (`due`, `paid`,
 * `remaining`, `overpaid`) et tous ses paiements pour l'événement, annulés compris, du plus ancien au plus récent.
 *
 * @property DuesRowDTO $resource
 */
class EventDuesRowResource extends PersonNameResource
{
    public function toArray(Request $request): array
    {
        $subscription = $this->resource->subscription;
        $member = $subscription->user;

        return [
            'member'       => [
                ...$this->person($member),
                'nick_name'   => $member->nick_name,
                'voice_group' => $member->profile?->voiceGroup?->abbreviation,
                'voice'       => $member->profile?->voice?->name,
            ],
            'subscription' => [
                'guests_count' => (int) $subscription->guests_count,
                'cancelled_at' => $subscription->cancelled_at?->toIso8601String(),
            ],
            ...$this->resource->situation->toArray(),
            'payments'     => DuesPaymentResource::collection($this->resource->payments),
        ];
    }
}
