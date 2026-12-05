<?php

namespace App\Http\Resources;

use App\Models\EventSubscription;
use Illuminate\Http\Request;

/**
 * Une ligne de la liste des inscrits (KAN-119) : l'inscription et le membre (identité, surnom et pupitre, comme la liste de
 * saisie des présences), pour le responsable de l'événement et le droit « gérer les événements ».
 *
 * @property EventSubscription $resource
 */
class EventSubscriptionResource extends OwnSubscriptionResource
{
    public function toArray(Request $request): array
    {
        $member = $this->resource->user;

        return [
            ...parent::toArray($request),
            'member' => [
                'id'          => $member->id,
                'uuid'        => $member->uuid,
                'last_name'   => $member->last_name,
                'first_name'  => $member->firstnames->isEmpty() ? null : $member->firstnames->pluck('first_name')->implode(' '),
                'nick_name'   => $member->nick_name,
                'voice_group' => $member->profile?->voiceGroup?->abbreviation,
                'voice'       => $member->profile?->voice?->name,
            ],
        ];
    }
}
