<?php

namespace App\Support;

use App\Models\SongScore;
use Illuminate\Support\Facades\URL;

// Adresse d'ouverture d'une partition (KAN-100) : signée, relative (`/api/scores/12/file?expires=…&signature=…`) et de courte
// durée (`kantica.scores.url_minutes`). Un nouvel onglet n'envoie pas le jeton Bearer : la signature tient lieu de droit. Elle
// est relative pour rester valable derrière le proxy du front (même origine, autre hôte). Une partition masquée ne s'ouvre
// que par une adresse émise pour l'admin (`admin=1`, couvert par la signature : il ne se rajoute pas à la main)
final class SongScoreUrl
{
    public static function for(SongScore $score, bool $forAdmin): string
    {
        return URL::temporarySignedRoute(
            'scores.file',
            now()->addMinutes((int) config('kantica.scores.url_minutes')),
            ['score' => $score->id, ...($forAdmin ? ['admin' => 1,] : []),],
            absolute: false,
        );
    }
}
