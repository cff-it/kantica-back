<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\AssignSongToMassPartDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use App\Repositories\SongRepository;
use Illuminate\Support\Facades\DB;

// Cantique d'une partie de messe (KAN-7) : associé ou remplacé (un seul par partie). Le nouveau cantique reçoit l'ordre de
// chant par défaut, celui du répertoire ; choisir de nouveau le même cantique ne change rien, pour ne pas perdre un ordre
// réglé (KAN-17). Ouvert aux trois rôles (MassPolicy::update, contrôlée par la route et la requête). Renvoie la messe
// composée
readonly class AssignSongToMassPartAction
{
    public function __construct(
        private MassRepository $masses,
        private SongRepository $songs,
    ) {}

    public function __invoke(AssignSongToMassPartDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $part = $this->masses->findPartOfMassForUpdate($dto->massId, $dto->partId);

            if ($this->masses->findPartSong($part)?->song_id === $dto->songId) {
                return;
            }

            $this->masses->replacePartSong($part, $this->songs->findWithSectionsForUpdate($dto->songId));
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
