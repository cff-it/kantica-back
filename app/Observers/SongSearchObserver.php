<?php

namespace App\Observers;

use App\Models\Song;
use App\Support\SongSearchText;

// Texte de recherche tiré du chant lui-même (KAN-101) : titre, noms usuels, auteur et cote, recalculés à chaque
// enregistrement du modèle, d'où qu'il vienne (action, jeu de démonstration, script). Ses strophes et ce qu'il cite
// (catégories, livrets, messe chantée) sont recalculés par SongRepository::refreshSearch, appelé par les actions qui les
// modifient
class SongSearchObserver
{
    public function saving(Song $song): void
    {
        $song->forceFill(SongSearchText::own($song));
    }
}
