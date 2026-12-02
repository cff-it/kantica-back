<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Réglages de la chorale (KAN-106, KAN-109) : `mass_time`, l'heure habituelle des messes (« HH:MM », ou null tant qu'elle
 * n'est pas réglée), proposée à la création d'une messe ; `aelf_zone`, le calendrier liturgique des lectures du jour
 * (`afrique`, `belgique`, `canada`, `france`, `luxembourg`, `monaco`, `romain`, `suisse`)
 *
 * @property array{mass_time: string|null, aelf_zone: string} $resource
 */
class ChoirSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'mass_time' => $this->resource['mass_time'],
            'aelf_zone' => $this->resource['aelf_zone'],
        ];
    }
}
