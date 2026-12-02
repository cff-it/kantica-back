<?php

namespace App\Actions\Song;

use App\Models\SongScore;
use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;

// Masquer ou montrer une partition (KAN-100, admin)
readonly class UpdateSongScoreAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId, int $scoreId, bool $isMasked): SongScore
    {
        $score = $this->scores->findForSong($this->songs->findById($songId), $scoreId);

        return $this->scores->update($score, ['is_masked' => $isMasked,]);
    }
}
