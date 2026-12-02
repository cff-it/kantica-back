<?php

namespace App\Actions\Song;

use App\Repositories\SongRepository;

// Recalcule le texte de recherche (KAN-101) de tous les chants, depuis la base : migration qui crée les colonnes, jeu de
// démonstration, commande `app:refresh-song-search` après une écriture faite hors de l'application (script, console).
// Renvoie le nombre de chants traités
readonly class RefreshSongSearchAction
{
    public function __construct(private SongRepository $songs) {}

    public function __invoke(): int
    {
        return $this->songs->refreshAllSearch();
    }
}
