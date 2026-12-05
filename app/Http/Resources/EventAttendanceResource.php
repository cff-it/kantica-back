<?php

namespace App\Http\Resources;

use App\DTOs\Event\EventAttendanceListDTO;
use App\Models\External;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Écran « Saisir les présences » (US-11) : l'événement, le compteur « 5 / 9 présents » (membres seulement) et un membre par
 * ligne avec sa voix et sa case cochée.
 *
 * Depuis KAN-121 : l'en-tête porte le type, la fin, le lieu et le réglage des inscriptions de l'événement ; chaque membre, son
 * surnom et `subscribed` (inscription en cours) ; `externals` liste les externes attendus (invités des inscriptions en
 * cours, `guest_of` : le membre qui invite) ou déjà présents, chacun avec sa case. Les externes ne comptent pas dans
 * `present_count` ni `total_count`.
 *
 * @property EventAttendanceListDTO $resource
 */
class EventAttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $event = $this->resource->event;
        $present = array_flip($this->resource->presentIds);
        $subscribed = array_flip($this->resource->subscribedIds);
        $presentExternals = array_flip($this->resource->presentExternalIds);
        $guestHosts = $this->resource->guestHosts;

        return [
            'event'         => [
                'id'                    => $event->id,
                'uuid'                  => $event->uuid,
                'name'                  => $event->name,
                'date_start'            => $event->date_start->toIso8601String(),
                'date_end'              => $event->date_end?->toIso8601String(),
                'type'                  => EventTypeResource::make($event->type),
                'place'                 => $event->place === null ? null : ['id' => $event->place->id, 'name' => $event->place->name,],
                'subscriptions_enabled' => $event->subscriptions_enabled,
            ],
            'present_count' => count($present),
            'total_count'   => $this->resource->members->count(),
            'members'       => $this->resource->members
                ->map(fn (User $member) => [
                    'id' => $member->id,
                    // Identité et voix suivent le format de la fiche : une seule définition à maintenir
                    ...Arr::only(
                        MemberProfileResource::make($member)->resolve($request),
                        ['last_name', 'first_name', 'voice_group', 'voice',],
                    ),
                    'nick_name'  => $member->nick_name,
                    'subscribed' => isset($subscribed[$member->id]),
                    'present'    => isset($present[$member->id]),
                ])
                ->all(),
            'externals'     => $this->resource->externals
                ->map(fn (External $external) => [
                    'id'         => $external->id,
                    'last_name'  => $external->last_name,
                    'first_name' => $external->first_name,
                    'type'       => $external->type->value,
                    'guest_of'   => $guestHosts[$external->id] ?? null,
                    'present'    => isset($presentExternals[$external->id]),
                ])
                ->values()
                ->all(),
        ];
    }
}
