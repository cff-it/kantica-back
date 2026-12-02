<?php

namespace App\Actions\Song;

use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un cantique. Le droit (admin seulement, SongPolicy::delete) est contrôlé par la route, avant tout 404,
// puis par DeleteSongRequest : l'Action ne le vérifie pas, un appel depuis une commande ou un job ne serait donc pas
// contrôlé. Le cantique n'est lu qu'une fois (404 s'il n'existe pas) et supprimé par le modèle, pour que les événements
// Eloquent suivent. Partitions (KAN-100) : leurs lignes partent avec lui (clé étrangère en cascade) ; il est verrouillé
// avant la lecture de leurs fichiers, comme par un dépôt (qui passe donc avant, son fichier partant avec les autres, ou
// après, et reçoit un 404) ; les fichiers ne sont retirés du disque qu'une fois la suppression validée, même dans une
// transaction englobante : annulée, le chant revient avec ses partitions et leurs fichiers (revue de la PR)
readonly class DeleteSongAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId): void
    {
        DB::transaction(function () use ($songId): void {
            $song = $this->songs->findByIdForUpdate($songId);
            $paths = $this->scores->pathsForSong($song);
            $this->songs->delete($song);

            DB::afterCommit(fn () => $this->scores->deleteFiles($paths));
        });
    }
}
