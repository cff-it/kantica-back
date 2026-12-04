<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une ligne de l'historique de présence (KAN-22) : l'événement (UUID de sa fiche et type depuis KAN-117 ; date en UTC,
 * ISO 8601, que le front lit à l'heure de la chorale) et le statut du membre connecté, « Présent » ou « Absent ».
 *
 * @mixin Event
 */
class AttendanceHistoryItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'uuid'       => $this->uuid,
            'name'       => $this->name,
            'type'       => EventTypeResource::make($this->type),
            'date_start' => $this->date_start->toIso8601String(),
            'present'    => (bool) $this->present,
        ];
    }
}
