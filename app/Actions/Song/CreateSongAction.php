<?php

namespace App\Actions\Song;

use App\DTOs\Song\CreateSongDTO;
use App\Models\Song;
use App\Repositories\SongRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class CreateSongAction
{
    public function __construct(
        private SongRepository $songs,
        private SyncSongSectionsAction $syncSections,
    ) {}

    // Le cantique et ses sections sont enregistrés ensemble ou pas du tout
    public function __invoke(CreateSongDTO $dto): Song
    {
        try {
            return DB::transaction(function () use ($dto): Song {
                $song = $this->songs->create([
                    'title'     => $dto->title,
                    'author'    => $dto->author,
                    'reference' => $dto->reference,
                    'notes'     => $dto->notes,
                ]);

                if ($dto->sections !== []) {
                    ($this->syncSections)($song, $dto->sections);
                }

                return $song->load('sections');
            });
        } catch (UniqueConstraintViolationException) {
            // Filet : la même référence enregistrée par une autre requête entre le contrôle de CreateSongRequest et
            // l'écriture (index unique de `songs.reference`)
            throw ValidationException::withMessages([
                'reference' => ['Cette référence est déjà utilisée par un autre cantique.',],
            ]);
        }
    }
}
