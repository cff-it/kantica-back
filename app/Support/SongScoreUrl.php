<?php

namespace App\Support;

use App\Models\SongScore;
use Illuminate\Support\Facades\URL;

// Adresse d'ouverture d'une partition (KAN-100) : signée, relative (`/api/scores/12/file?expires=…&signature=…`) et de courte
// durée (`kantica.scores.url_minutes`). Un nouvel onglet n'envoie pas le jeton Bearer : la signature tient lieu de droit. Elle
// est relative pour rester valable derrière le proxy du front (même origine, autre hôte). Une partition masquée ne s'ouvre
// que par une adresse émise pour l'admin (`admin=1`, couvert par la signature : il ne se rajoute pas à la main). Comme toute
// adresse signée, elle ouvre le fichier à qui la détient (copiée, gardée dans un historique) : elle n'est donc posée que sur
// les partitions masquées, et ne vaut que `kantica.scores.admin_url_minutes` (10 minutes par défaut, revue de la PR)
final class SongScoreUrl
{
    public static function for(SongScore $score, bool $forAdmin): string
    {
        $admin = $forAdmin && $score->is_masked;
        $minutes = (int) config($admin ? 'kantica.scores.admin_url_minutes' : 'kantica.scores.url_minutes');

        return URL::temporarySignedRoute(
            'scores.file',
            now()->addMinutes($minutes),
            ['score' => $score->id, ...($admin ? ['admin' => 1,] : []),],
            absolute: false,
        );
    }
}
