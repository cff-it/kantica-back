<?php

namespace App\Http\Resources;

use App\Models\External;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un externe (KAN-115) : nom, prénom, type, téléphone et membre de rattachement (au format des membres d'une commission, avec
 * l'UUID de sa fiche), ou null.
 *
 * @property External $resource
 */
class ExternalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = $this->resource->member;

        return [
            'id'         => $this->resource->id,
            'last_name'  => $this->resource->last_name,
            'first_name' => $this->resource->first_name,
            'type'       => $this->resource->type->value,
            'phone'      => $this->resource->phone,
            'member'     => $member === null ? null : [
                'id'         => $member->id,
                'uuid'       => $member->uuid,
                'first_name' => $member->firstnames->isEmpty() ? null : $member->firstnames->pluck('first_name')->implode(' '),
                'last_name'  => $member->last_name,
            ],
        ];
    }
}
