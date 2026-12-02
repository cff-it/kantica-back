<?php

namespace App\Actions\Song;

use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;
use Illuminate\Support\Facades\DB;

// Retrait d'une partition (KAN-100, admin) : la ligne, dans une transaction après le verrou du chant (comme le dépôt : deux
// retraits ou une suppression du chant simultanés passent l'un après l'autre, le second reçoit un 404), puis le fichier, une
// fois le retrait validé, même dans une transaction englobante : annulée, la partition revient avec son fichier (revues de
// la PR)
readonly class DeleteSongScoreAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId, int $scoreId): void
    {
        DB::transaction(function () use ($songId, $scoreId): void {
            $score = $this->scores->findForSong($this->songs->findByIdForUpdate($songId), $scoreId);
            $this->scores->delete($score);

            DB::afterCommit(fn () => $this->scores->deleteFiles([$score->path,]));
        });
    }
}
