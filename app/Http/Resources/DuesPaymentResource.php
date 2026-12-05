<?php

namespace App\Http\Resources;

use App\Models\EventDuesPayment;
use Illuminate\Http\Request;

/**
 * Un paiement de cotisation (KAN-120), pour qui suit les cotisations : montant en ariary, date du paiement, commentaire,
 * qui l'a saisi et quand, et, s'il est annulé, quand et par qui. Un compte supprimé depuis donne null.
 *
 * @property EventDuesPayment $resource
 */
class DuesPaymentResource extends PersonNameResource
{
    public function toArray(Request $request): array
    {
        $payment = $this->resource;

        return [
            'id'           => $payment->id,
            'amount'       => $payment->amount,
            'paid_on'      => $payment->paid_on->toDateString(),
            'comment'      => $payment->comment,
            'recorded_by'  => $this->person($payment->recorder),
            'recorded_at'  => $payment->created_at->toIso8601String(),
            'cancelled_at' => $payment->cancelled_at?->toIso8601String(),
            'cancelled_by' => $payment->cancelled_at === null ? null : $this->person($payment->canceller),
        ];
    }
}
