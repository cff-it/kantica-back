<?php

namespace App\Actions\Song;

use App\Models\SongScore;
use App\Repositories\SongScoreRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Ouverture d'une partition par son adresse signée (KAN-100, voir SongScoreUrl) : le fichier, dans l'onglet. Une partition
// masquée ne s'ouvre que par une adresse émise pour l'admin ; un fichier disparu du disque donne un 404, comme une partition
// inconnue
readonly class OpenSongScoreAction
{
    public function __construct(private SongScoreRepository $scores) {}

    public function __invoke(int $scoreId, bool $issuedForAdmin): StreamedResponse
    {
        $score = $this->scores->findById($scoreId);

        if (($score->is_masked && !$issuedForAdmin) || !$this->scores->exists($score)) {
            throw (new ModelNotFoundException())->setModel(SongScore::class, [$scoreId,]);
        }

        return $this->scores->response($score);
    }
}
