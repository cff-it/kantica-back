<?php

namespace App\DTOs\Mass;

use Illuminate\Http\UploadedFile;

// Image envoyée pour les diapositives d'une messe (KAN-127), telle que validée par StoreMassSlideImageRequest : le fichier, et
// sa largeur et sa hauteur lues une seule fois, à la validation, avant toute orientation EXIF (revue de la PR)
final readonly class StoreMassSlideImageDTO
{
    public function __construct(
        public int $massId,
        public UploadedFile $file,
        public int $width,
        public int $height,
    ) {}
}
