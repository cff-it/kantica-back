<?php

namespace App\Http\Resources;

use App\Models\External;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Invité d'une inscription (KAN-119) : un externe, sans son téléphone ni son membre de rattachement.
 *
 * @property External $resource
 */
class SubscriptionGuestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->resource->id,
            'last_name'  => $this->resource->last_name,
            'first_name' => $this->resource->first_name,
            'type'       => $this->resource->type->value,
        ];
    }
}
