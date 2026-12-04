<?php

namespace App\Http\Resources;

use App\DTOs\Auth\CurrentUserDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compte connecté (`GET /api/me`) : les champs de UserResource, plus `rights` (KAN-114), les noms de ses droits dans l'ordre de
 * PermissionName (tous pour l'admin). Le front montre ou masque ses boutons et ses écrans d'après eux ; le back refuse de
 * toute façon ce qui n'est pas permis.
 *
 * @property CurrentUserDTO $resource
 */
class CurrentUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...UserResource::make($this->resource->user)->resolve($request),
            'rights' => $this->resource->rights,
        ];
    }
}
