<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Jour liturgique selon l'AELF (KAN-109) : `date` (celle des lectures : le dimanche pour une messe dominicale du samedi) et
 * `name`, le nom proposé pour la messe (« 2e dimanche de l'Avent »), ou null
 *
 * @property array{date: string, name: string|null} $resource
 */
class LiturgicalDayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->resource['date'],
            'name' => $this->resource['name'],
        ];
    }
}
