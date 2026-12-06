<?php

namespace App\Actions\Mass;

use App\Models\MassSlideImage;
use App\Repositories\MassRepository;
use App\Repositories\MassSlideImageRepository;
use App\Services\MassSlideImageService;
use App\Support\JpegOrientation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Image envoyée pour les diapositives d'une messe (KAN-127), avant d'être posée sur une diapositive (l'éditeur l'enregistre
 * ensuite dans ses objets). Le fichier est rangé sur le disque des images, sous l'UUID de la messe et un nom aléatoire dont
 * l'extension vient du contenu, **avant** la transaction : son écriture ne tient pas le verrou de la messe. La ligne est créée
 * messe verrouillée (100 images au plus par messe) ; si elle n'est pas écrite (limite atteinte, messe supprimée entre-temps,
 * erreur), le fichier rangé est retiré.
 *
 * Taille affichée : celle du fichier, largeur et hauteur échangées quand l'orientation EXIF d'un JPEG le tourne d'un quart de
 * tour (le navigateur l'applique ; JpegOrientation)
 */
readonly class StoreMassSlideImageAction
{
    public function __construct(
        private MassRepository $masses,
        private MassSlideImageRepository $images,
        private MassSlideImageService $service,
    ) {}

    public function __invoke(int $massId, UploadedFile $file): MassSlideImage
    {
        $mime = (string) $file->getMimeType();
        $size = @getimagesize($file->getRealPath());

        if ($size === false) {
            throw new RuntimeException('Image envoyée illisible après sa validation.');
        }

        $orientation = $mime === 'image/jpeg' ? JpegOrientation::read((string) file_get_contents($file->getRealPath())) : 1;
        [$width, $height] = JpegOrientation::swapsSides($orientation) ? [$size[1], $size[0],] : [$size[0], $size[1],];
        $path = $this->images->storeFile($file, $this->masses->findById($massId));

        try {
            return DB::transaction(function () use ($massId, $file, $path, $mime, $width, $height, $orientation): MassSlideImage {
                $this->masses->findByIdForUpdate($massId);
                $this->service->ensureRoom($massId);

                return $this->images->create([
                    'mass_id'     => $massId,
                    'path'        => $path,
                    'mime'        => $mime,
                    'width'       => $width,
                    'height'      => $height,
                    'orientation' => $orientation,
                    'size'        => (int) $file->getSize(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->images->deleteFiles([$path,]);

            throw $exception;
        }
    }
}
