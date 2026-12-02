<?php

namespace App\Actions\Song;

use App\Models\SongScore;
use App\Repositories\SongRepository;
use App\Repositories\SongScoreRepository;
use Illuminate\Support\Facades\DB;

// Masquer ou montrer une partition (KAN-100, admin). Le chant est verrouillé, comme pour le dépôt et le retrait : une
// suppression simultanée du chant ou de la partition passe avant (404) ou après (revue de la PR)
readonly class UpdateSongScoreAction
{
    public function __construct(
        private SongRepository $songs,
        private SongScoreRepository $scores,
    ) {}

    public function __invoke(int $songId, int $scoreId, bool $isMasked): SongScore
    {
        return DB::transaction(fn (): SongScore => $this->scores->update(
            $this->scores->findForSong($this->songs->findByIdForUpdate($songId), $scoreId),
            ['is_masked' => $isMasked,],
        ));
    }
}
