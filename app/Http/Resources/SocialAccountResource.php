<?php

namespace App\Http\Resources;

use App\DTOs\Auth\SocialAccountStateDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de « Comptes liés » (KAN-2) : un fournisseur, et le compte qui y est lié.
 *
 * @property SocialAccountStateDTO $resource
 */
class SocialAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $account = $this->resource->account;

        return [
            'provider'   => $this->resource->provider->value,
            // Le fournisseur a ses clés : « Lier » est possible
            'available'  => $this->resource->available,
            'linked'     => $account !== null,
            // Adresse et nom du compte chez le fournisseur, tels qu'il les a donnés à la dernière connexion
            'email'      => $account?->email,
            'name'       => $account?->name,
            'linked_at'  => $account?->created_at->toIso8601String(),
            // Faux quand ce compte lié est le dernier moyen de connexion : « Délier » est refusé
            'can_unlink' => $this->resource->canUnlink,
        ];
    }
}
