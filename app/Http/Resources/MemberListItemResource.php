<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Ligne de la liste des membres (US-08) : identité, voix, coordonnées (droit « gérer les membres ») et statut du compte (badge
 * « En attente »).
 *
 * @mixin User
 */
class MemberListItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Identité, voix et contacts suivent le format de la fiche : une seule définition à maintenir
        $profile = MemberProfileResource::make($this->resource)->resolve($request);

        return [
            'id'     => $this->id,
            // Adresse de la fiche (`/members/{uuid}`, KAN-113)
            'uuid'   => $this->uuid,
            ...Arr::only($profile, ['last_name', 'first_name', 'voice_group', 'voice',]),
            // Coordonnées : à qui gère les membres seulement (KAN-114 : la liste sert aussi à choisir les animateurs d'une
            // messe, avec le droit « régler les messes »)
            ...($request->user()?->can('viewContacts', UserProfile::class)
                ? Arr::only($profile, ['phone', 'contact_mail',])
                : []),
            'status' => $this->status?->value,
        ];
    }
}
