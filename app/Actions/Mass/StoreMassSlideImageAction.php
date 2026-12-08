<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\StoreMassSlideImageDTO;
use App\Models\MassSlideImage;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideImageRepository;
use App\Services\MassSlideImageService;
use App\Support\JpegOrientation;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Image envoyée pour les diapositives d'une messe (KAN-127), avant d'être posée sur une diapositive (l'éditeur l'enregistre
 * ensuite dans ses objets). Le fichier est rangé sur le disque des images, sous l'UUID de la messe et un nom aléatoire dont
 * l'extension vient du contenu, **avant** la transaction : son écriture ne tient pas le verrou de la messe. La ligne est créée
 * messe verrouillée (100 images au plus par messe) ; si elle n'est pas écrite (limite atteinte, messe supprimée entre-temps,
 * erreur), le fichier rangé est retiré.
 *
 * Taille affichée : celle lue à la validation (StoreMassSlideImageDTO), largeur et hauteur échangées quand l'orientation EXIF
 * d'un JPEG le tourne d'un quart de tour (le navigateur l'applique ; JpegOrientation)
 */
readonly class StoreMassSlideImageAction
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideImageRepository $images,
        private MassSlideImageService $service,
    ) {}

    public function __invoke(StoreMassSlideImageDTO $dto): MassSlideImage
    {
        $mime = (string) $dto->file->getMimeType();
        $orientation = $mime === 'image/jpeg' ? JpegOrientation::read((string) file_get_contents($dto->file->getRealPath())) : 1;
        [$width, $height] = JpegOrientation::swapsSides($orientation) ? [$dto->height, $dto->width,] : [$dto->width, $dto->height,];
        $path = $this->images->storeFile($dto->file, $this->masses->findById($dto->massId));

        try {
            return DB::transaction(function () use ($dto, $path, $mime, $width, $height, $orientation): MassSlideImage {
                $this->masses->findByIdForUpdate($dto->massId);
                $this->service->ensureRoom($dto->massId);

                return $this->images->create([
                    'mass_id'     => $dto->massId,
                    'path'        => $path,
                    'mime'        => $mime,
                    'width'       => $width,
                    'height'      => $height,
                    'orientation' => $orientation,
                    'size'        => (int) $dto->file->getSize(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->images->deleteFiles([$path,]);

            throw $exception;
        }
    }
}
