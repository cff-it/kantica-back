<?php

namespace App\Http\Resources;

use App\Enums\MassStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Statut du programme d'une messe (KAN-110) et jeton de son lien (`/public/masses/{jeton}` côté front, KAN-11) : `null`
// pour un brouillon, dont le lien ne mène nulle part
class MassShareResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->effectiveStatus();

        return [
            'id'          => $this->id,
            'status'      => $status->value,
            'share_token' => $status === MassStatus::Draft ? null : $this->share_token,
        ];
    }
}
