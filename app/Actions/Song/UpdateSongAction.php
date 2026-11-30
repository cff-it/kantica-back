<?php

namespace App\Actions\Song;

use App\DTOs\Song\UpdateSongDTO;
use App\Models\Song;
use App\Repositories\SongRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class UpdateSongAction
{
    public function __construct(
        private SongRepository $songs,
        private SyncSongSectionsAction $syncSections,
    ) {}

    // Le cantique et ses sections sont enregistrés ensemble ou pas du tout (un 422 sur les sections annule aussi le titre).
    // Sans liste de sections dans la requête, les sections existantes sont conservées. Une liste ne peut pas être vide
    // (UpdateSongRequest) : un cantique garde au moins une section. Les sections absentes de la liste sont supprimées, sauf
    // celles que l'ordre d'une messe utilise (SyncSongSectionsAction).
    public function __invoke(UpdateSongDTO $dto): Song
    {
        try {
            return DB::transaction(function () use ($dto): Song {
                $song = $this->songs->update($this->songs->findByIdForUpdate($dto->id), [
                    'title'     => $dto->title,
                    'author'    => $dto->author,
                    'reference' => $dto->reference,
                    'notes'     => $dto->notes,
                ]);

                if ($dto->sections !== null) {
                    ($this->syncSections)($song, $dto->sections);
                }

                // Sans `theme_ids` dans la requête, les thèmes restent ceux du cantique, comme les sections (KAN-23)
                if ($dto->themeIds !== null) {
                    $this->songs->setThemes($song, $dto->themeIds);
                }

                return $song->load(['sections', 'themes',]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : la même référence enregistrée par une autre requête entre le contrôle de UpdateSongRequest et
            // l'écriture (index unique de `songs.reference`). Une autre contrainte unique (uuid) n'est pas une référence
            // déjà prise : l'exception est relancée telle quelle
            if (!$this->songs->isReferenceViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'reference' => ['Cette référence est déjà utilisée par un autre cantique.',],
            ]);
        }
    }
}
