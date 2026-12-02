<?php

namespace App\Actions\Song;

use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;

// Retrait d'une partition (KAN-100, admin) : la ligne, puis le fichier
readonly class DeleteSongScoreAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId, int $scoreId): void
    {
        $score = $this->scores->findForSong($this->songs->findById($songId), $scoreId);
        $this->scores->delete($score);
        $this->scores->deleteFiles([$score->path,]);
    }
}
