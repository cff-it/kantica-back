<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Préférences d'un compte (KAN-103) : `song_list_columns` (informations de la liste du répertoire : `author`, `categories`,
 * `mass_setting`, `reference`, `last_sung`), `theme` (`light`, `dark` ou null) et `lyrics_size` (cran de -3 à 4, ou null)
 *
 * @property array{song_list_columns: list<string>, theme: string|null, lyrics_size: int|null} $resource
 */
class UserPreferencesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'song_list_columns' => $this->resource['song_list_columns'],
            'theme'             => $this->resource['theme'],
            'lyrics_size'       => $this->resource['lyrics_size'],
        ];
    }
}
