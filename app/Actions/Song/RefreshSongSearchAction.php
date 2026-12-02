<?php

namespace App\Actions\Song;

use App\Repositories\SongRepository;

// Texte de recherche (KAN-101) recalculé depuis la base. Par défaut, celui des seuls chants dont il n'a jamais été calculé
// (`search_title` NULL) : étape d'`app:deploy`, jouée à chaque démarrage du conteneur, qui remplit les colonnes créées par la
// migration sans tout recalculer ni verrouiller à chaque fois (revue de la PR). `$all` : tous les chants, pour la commande
// `app:refresh-song-search` (après une écriture faite hors de l'application) et le jeu de démonstration. Renvoie le nombre
// de chants traités
readonly class RefreshSongSearchAction
{
    public function __construct(private SongRepository $songs) {}

    public function __invoke(bool $all = false): int
    {
        return $this->songs->refreshAllSearch($all);
    }
}
