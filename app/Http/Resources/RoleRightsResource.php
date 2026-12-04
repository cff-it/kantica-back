<?php

namespace App\Http\Resources;

use App\DTOs\User\RoleRightsDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Droits d'un rôle (KAN-114) : `name` (`admin`, `bureau`, `membre`), `rights` (dans l'ordre de PermissionName) et `editable`
 * (faux pour l'admin, qui a tous les droits).
 *
 * @property RoleRightsDTO $resource
 */
class RoleRightsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name'     => $this->resource->role->value,
            'rights'   => $this->resource->rights,
            'editable' => $this->resource->editable,
        ];
    }
}
