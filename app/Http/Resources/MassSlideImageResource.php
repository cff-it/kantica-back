<?php

namespace App\Http\Resources;

use App\Models\MassSlideImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Image envoyée pour les diapositives (KAN-127) : son UUID, que cite un objet image, son type, sa taille affichée en pixels
 * (orientation appliquée) et son poids en octets
 *
 * @mixin MassSlideImage
 */
class MassSlideImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid'   => $this->uuid,
            'mime'   => $this->mime,
            'width'  => $this->width,
            'height' => $this->height,
            'size'   => $this->size,
        ];
    }
}
