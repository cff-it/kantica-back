<?php

namespace App\Http\Resources;

use App\Models\Event;
use App\Support\ChoirTime;
use Illuminate\Http\Request;

/**
 * Fiche d'un événement (KAN-118), pour tout membre : la ligne de la liste, le responsable, le nombre d'inscrits et ce que le
 * compte connecté peut faire (`can`). Jamais la liste nominative des inscrits ni les cotisations, réservées (KAN-119,
 * KAN-120). `can.delete` suppose l'événement sans présence, inscription ni paiement ; `can.record_attendances`, un
 * événement non annulé dont le jour est arrivé (règle du jour J).
 *
 * @mixin Event
 */
class EventDetailResource extends EventResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManage = $user?->can('update', $this->resource) ?? false;

        return [
            ...parent::toArray($request),
            'manager'              => $this->manager === null ? null : [
                'id'         => $this->manager->id,
                'uuid'       => $this->manager->uuid,
                'first_name' => $this->manager->firstnames->isEmpty()
                    ? null
                    : $this->manager->firstnames->pluck('first_name')->implode(' '),
                'last_name'  => $this->manager->last_name,
            ],
            'subscriptions_count'  => (int) $this->subscriptions_count,
            'attendances_recorded' => $this->attendances_recorded_at !== null,
            'can'                  => [
                'update'             => $canManage,
                'cancel'             => $canManage,
                'delete'             => ($user?->can('delete', $this->resource) ?? false) && !$this->hasRecords(),
                'record_attendances' => ($user?->can('manageAttendances', Event::class) ?? false)
                    && $this->cancelled_at === null
                    && !$this->date_start->greaterThan(ChoirTime::endOfToday()),
            ],
        ];
    }

    private function hasRecords(): bool
    {
        return (bool) $this->resource->getAttribute('has_checks')
            || (int) $this->subscriptions_count > 0
            || (bool) $this->resource->getAttribute('has_payments');
    }
}
