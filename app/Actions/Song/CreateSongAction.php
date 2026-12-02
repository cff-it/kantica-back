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
                $this->songs->lockMassSetting($dto->massSettingId);

                $song = $this->songs->create([
                    'title'     => $dto->title,
                    'author'    => $dto->author,
                    'reference' => $dto->reference,
                    'notes'     => $dto->notes,
                    'aliases'   => $dto->aliases,
                    'mass_setting_id' => $dto->massSettingId,
                ]);

                if ($dto->sections !== []) {
                    ($this->syncSections)($song, $dto->sections);
                }

                $this->songs->setCategories($song, $dto->categoryIds);
                $this->songs->setLibretti($song, $dto->librettoPages);
                $this->songs->setLinks($song, $dto->linkUrls);

                // Texte de recherche (KAN-101) : strophes, catégories, livrets et messe chantée viennent d'être enregistrés
                $this->songs->refreshSearch([$song->id,]);

                return $song->load(['sections', 'categories', 'libretti', 'massSetting', 'links.linkType', 'scores',]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : la même référence enregistrée par une autre requête entre le contrôle de CreateSongRequest et
            // l'écriture (index unique de `songs.reference`). Une autre contrainte unique (uuid) n'est pas une référence
            // déjà prise : l'exception est relancée telle quelle
            if (!$this->songs->isReferenceViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'reference' => ['Cette cote est déjà utilisée par un autre chant.',],
            ]);
        }
    }
}
