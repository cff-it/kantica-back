<?php

namespace App\Support;

/**
 * Image d'une diapositive prête pour le PPTX (KAN-127) : dimensions affichées (orientation EXIF appliquée, comme dans le
 * navigateur), orientation, et octets à embarquer. Pour un JPEG, l'orientation est remise à 1 dans ces octets
 * (JpegOrientation::reset) : PowerPoint montre alors les pixels tels quels, et MassSlideDeck tourne le dessin du quart de tour
 * qui convient, quel que soit le comportement de PowerPoint face à l'EXIF
 */
final readonly class SlideImageFile
{
    // Quart de tour à donner aux pixels pour les montrer comme le navigateur, par orientation EXIF. Les orientations en miroir
    // (2, 4, 5, 7) gardent leur miroir : PhpPresentation ne sait pas retourner une image
    private const array ROTATIONS = [1 => 0, 2 => 0, 3 => 180, 4 => 180, 5 => 90, 6 => 90, 7 => 270, 8 => 270,];

    public function __construct(
        public string $uuid,
        public string $mime,
        public int $width,
        public int $height,
        public int $orientation,
        public string $contents,
    ) {}

    // Rotation du dessin, en degrés dans le sens des aiguilles d'une montre
    public function rotation(): int
    {
        return self::ROTATIONS[$this->orientation] ?? 0;
    }

    public function extension(): string
    {
        return $this->mime === 'image/png' ? 'png' : 'jpg';
    }
}
