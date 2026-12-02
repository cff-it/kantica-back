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
                $current = $this->songs->findByIdForUpdate($dto->id);

                if ($dto->setsMassSetting) {
                    $this->songs->lockMassSetting($dto->massSettingId);
                }

                $song = $this->songs->update($current, [
                    'title'     => $dto->title,
                    'author'    => $dto->author,
                    'reference' => $dto->reference,
                    'notes'     => $dto->notes,
                    // Sans `aliases` dans la requête, les noms usuels restent ceux du chant (KAN-98)
                    ...($dto->aliases === null ? [] : ['aliases' => $dto->aliases,]),
                    // Sans `mass_setting_id` dans la requête, la messe chantée reste (KAN-99)
                    ...($dto->setsMassSetting ? ['mass_setting_id' => $dto->massSettingId,] : []),
                ]);

                if ($dto->sections !== null) {
                    ($this->syncSections)($song, $dto->sections);
                }

                // Sans `category_ids` dans la requête, les catégories restent celles du chant, comme les strophes
                if ($dto->categoryIds !== null) {
                    $this->songs->setCategories($song, $dto->categoryIds);
                }

                // Sans `libretti` dans la requête, les pages restent celles du chant (KAN-96)
                if ($dto->librettoPages !== null) {
                    $this->songs->setLibretti($song, $dto->librettoPages);
                }

                // Sans `links` dans la requête, les liens restent (KAN-100)
                if ($dto->linkUrls !== null) {
                    $this->songs->setLinks($song, $dto->linkUrls);
                }

                // Texte de recherche (KAN-101) : strophes, catégories, livrets et messe chantée viennent d'être enregistrés
                $this->songs->refreshSearch([$song->id,]);

                return $song->load(['sections', 'categories', 'libretti', 'massSetting', 'links.linkType', 'scores',]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : la même référence enregistrée par une autre requête entre le contrôle de UpdateSongRequest et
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
