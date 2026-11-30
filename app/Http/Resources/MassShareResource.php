<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Partage d'une messe (KAN-11) : son état et le jeton de son lien (`/public/masses/{jeton}` côté front), `null` une fois le
// partage arrêté
class MassShareResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'is_public'   => $this->is_public,
            'share_token' => $this->share_token,
        ];
    }
}
