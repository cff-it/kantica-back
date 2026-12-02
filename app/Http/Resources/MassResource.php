<?php

namespace App\Http\Resources;

use App\Models\MassRoleAssignment;
use App\Models\User;
use App\Support\MemberSortKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'uuid'              => $this->uuid,
            'date'              => $this->date->toDateString(),
            // Heure (« HH:MM ») ou null, et « Messe dominicale » (KAN-106)
            'time'              => $this->time,
            'is_sunday_mass'    => $this->is_sunday_mass,
            'liturgical_name'   => $this->liturgical_name,
            'prayer_cycle'      => $this->prayer_cycle?->value,
            // Temps liturgique (KAN-21) : calculé d'après la date (LiturgicalCalendar), jamais saisi
            'liturgical_season' => $this->liturgicalSeason()->value,
            'notes'             => $this->notes,
            // Statut du programme (KAN-110) : `draft`, `ready` ou `done` (prêt et date passée)
            'status'            => $this->effectiveStatus()->value,
            // Liste des messes (KAN-21, colonne « Chants » : « 5 / 18 chants ») : les éléments qui acceptent un chant (KAN-107),
            // et ceux qui en ont un
            'parts_count'       => $this->whenCounted('parts'),
            'ready_parts_count' => $this->whenCounted('ready_parts'),
            'parts'           => MassPartResource::collection($this->whenLoaded('parts')),
            'role_assignments' => $this->whenLoaded(
                'roleAssignments',
                fn () => $this->roleAssignments->map(fn ($a) => [
                    'user'  => $a->user?->last_name,
                    'role'  => $a->massRole?->name,
                    'notes' => $a->notes,
                ]),
            ),
            // Animateurs (KAN-26) : composition seulement, triés par nom puis prénom comme la liste des membres
            'animators'       => $this->whenLoaded(
                'animationAssignments',
                fn () => $this->animationAssignments
                    ->map(fn (MassRoleAssignment $assignment) => $assignment->user)
                    ->sortBy(fn (User $member) => MemberSortKey::of($member))
                    ->values()
                    ->map(fn (User $member) => [
                        'id'         => $member->id,
                        'first_name' => $member->firstnames->isEmpty() ? null : $member->firstnames->pluck('first_name')->implode(' '),
                        'last_name'  => $member->last_name,
                    ])
                    ->all(),
            ),
            'created_at'      => $this->created_at->toIso8601String(),
        ];
    }
}
