<?php

namespace App\Http\Resources;

use App\DTOs\Event\MyDuesDTO;
use App\Models\EventDuesPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une cotisation de « Mes cotisations » (KAN-120) : l'événement (comme une ligne de la liste des événements), le montant
 * par personne, la situation du membre en ariary (`due`, `paid`, `remaining`, `overpaid`) et ses paiements non annulés
 * (montant et date ; le commentaire reste au bureau).
 *
 * @property MyDuesDTO $resource
 */
class MyDuesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $event = $this->resource->event;

        return [
            'event'       => EventResource::make($event),
            'dues_amount' => $event->dues_amount,
            ...$this->resource->situation->toArray(),
            'payments'    => $this->resource->payments
                ->map(fn (EventDuesPayment $payment) => [
                    'id'      => $payment->id,
                    'amount'  => $payment->amount,
                    'paid_on' => $payment->paid_on->toDateString(),
                ])
                ->values(),
        ];
    }
}
