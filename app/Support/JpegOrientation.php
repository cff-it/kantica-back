<?php

namespace App\Support;

/**
 * Orientation EXIF d'un JPEG (KAN-127) : le sens dans lequel l'appareil tenait la photo. Le navigateur l'applique à l'écran ;
 * le PPTX tourne l'image lui-même (MassSlideDeck), après l'avoir remise à 1 dans la copie qu'il embarque : le fichier s'y
 * affiche alors pareil, que PowerPoint lise l'orientation EXIF ou non. Lue et écrite sur les octets du fichier, sans
 * l'extension exif de PHP ni GD (la préprod n'a pas GD pour le JPEG).
 *
 * Valeurs : 1 normale ; 2 retournée de gauche à droite ; 3 tournée d'un demi-tour ; 4 retournée de haut en bas ; 5 à 8 tournées
 * d'un quart de tour (5 et 7 retournées aussi), largeur et hauteur échangées à l'affichage.
 */
final class JpegOrientation
{
    private const int TAG = 0x0112;

    private const int TYPE_SHORT = 3;

    // 1 sans orientation lisible (PNG, JPEG sans EXIF, valeur hors de 1 à 8)
    public static function read(string $jpeg): int
    {
        $field = self::field($jpeg);

        if ($field === null) {
            return 1;
        }

        $value = self::short($jpeg, $field['position'], $field['bigEndian']);

        return $value >= 1 && $value <= 8 ? $value : 1;
    }

    // Les mêmes octets, orientation remise à 1 ; inchangés sans orientation
    public static function reset(string $jpeg): string
    {
        $field = self::field($jpeg);

        if ($field === null) {
            return $jpeg;
        }

        return substr_replace($jpeg, $field['bigEndian'] ? "\x00\x01" : "\x01\x00", $field['position'], 2);
    }

    // Quart de tour : la largeur et la hauteur affichées sont celles du fichier, échangées
    public static function swapsSides(int $orientation): bool
    {
        return $orientation >= 5 && $orientation <= 8;
    }

    /**
     * Les deux octets de la valeur de l'orientation (étiquette 0x0112 du premier répertoire EXIF) et l'ordre des octets, ou
     * `null` : segments parcourus depuis le début du fichier jusqu'à l'image compressée
     *
     * @return array{position: int, bigEndian: bool}|null
     */
    private static function field(string $jpeg): ?array
    {
        $length = strlen($jpeg);

        if ($length < 4 || substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return null;
        }

        $position = 2;

        while ($position + 4 <= $length) {
            if ($jpeg[$position] !== "\xFF") {
                return null;
            }

            $marker = ord($jpeg[$position + 1]);

            // Octet de remplissage entre deux segments
            if ($marker === 0xFF) {
                $position++;

                continue;
            }

            // Image compressée ou fin du fichier : plus de métadonnées
            if ($marker === 0xDA || $marker === 0xD9) {
                return null;
            }

            // Marqueurs sans longueur
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $position += 2;

                continue;
            }

            $end = $position + 2 + self::short($jpeg, $position + 2, true);

            if ($end <= $position + 3 || $end > $length) {
                return null;
            }

            // Un autre segment APP1 (XMP) porte un autre en-tête
            if ($marker === 0xE1 && substr($jpeg, $position + 4, 6) === "Exif\x00\x00") {
                return self::inTiff($jpeg, $position + 10, $end);
            }

            $position = $end;
        }

        return null;
    }

    /**
     * Dans les données EXIF, de `$start` (en-tête TIFF) à `$end` (exclu)
     *
     * @return array{position: int, bigEndian: bool}|null
     */
    private static function inTiff(string $jpeg, int $start, int $end): ?array
    {
        if ($start + 8 > $end) {
            return null;
        }

        $order = substr($jpeg, $start, 2);

        if ($order !== 'MM' && $order !== 'II') {
            return null;
        }

        $bigEndian = $order === 'MM';

        if (self::short($jpeg, $start + 2, $bigEndian) !== 42) {
            return null;
        }

        $directory = $start + self::long($jpeg, $start + 4, $bigEndian);

        if ($directory < $start + 8 || $directory + 2 > $end) {
            return null;
        }

        $count = self::short($jpeg, $directory, $bigEndian);

        for ($index = 0; $index < $count; $index++) {
            $entry = $directory + 2 + $index * 12;

            if ($entry + 12 > $end) {
                return null;
            }

            if (self::short($jpeg, $entry, $bigEndian) !== self::TAG) {
                continue;
            }

            // Une seule valeur courte, rangée dans les deux premiers octets du champ de valeur
            if (self::short($jpeg, $entry + 2, $bigEndian) !== self::TYPE_SHORT || self::long($jpeg, $entry + 4, $bigEndian) !== 1) {
                return null;
            }

            return ['position' => $entry + 8, 'bigEndian' => $bigEndian,];
        }

        return null;
    }

    private static function short(string $bytes, int $position, bool $bigEndian): int
    {
        return unpack($bigEndian ? 'n' : 'v', $bytes, $position)[1];
    }

    private static function long(string $bytes, int $position, bool $bigEndian): int
    {
        return unpack($bigEndian ? 'N' : 'V', $bytes, $position)[1];
    }
}
