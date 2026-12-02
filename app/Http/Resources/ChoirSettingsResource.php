<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Réglages de la chorale (KAN-106) : `mass_time`, l'heure habituelle des messes (« HH:MM », ou null tant qu'elle n'est pas
 * réglée), proposée à la création d'une messe
 *
 * @property array{mass_time: string|null} $resource
 */
class ChoirSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'mass_time' => $this->resource['mass_time'],
        ];
    }
}
