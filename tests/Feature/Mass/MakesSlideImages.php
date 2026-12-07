<?php

namespace Tests\Feature\Mass;

use Illuminate\Http\UploadedFile;

// Images des diapositives (KAN-127) dans les tests : fichiers d'images réels (PNG fait par GD, JPEG de 4 × 2 pixels, EXIF
// d'orientation) et objets image et forme comme l'éditeur les pose
trait MakesSlideImages
{
    // JPEG de 4 × 2 pixels (moitié rouge, moitié bleue), sans EXIF
    private const string JPEG = '/9j/4AAQSkZJRgABAQAAYABgAAD/wAARCAACAAQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAw'
        .'IEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZ'
        .'WmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8v'
        .'P09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEI'
        .'FEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZ'
        .'aXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9sAQwAEBAQEBAQGBAQGCQYGBgkMCQkJ'
        .'CQwPDAwMDAwPEg8PDw8PDxISEhISEhISFRUVFRUVGRkZGRkcHBwcHBwcHBwc/9sAQwEEBQUHBwcMBwcMHRQQFB0dHR0dHR0dHR0dHR0dHR0dHR'
        .'0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0dHR0d/90ABAAB/9oADAMBAAIRAxEAPwD5x1T/AI/5f+A/+gis+tDVP+P+X/gP/oIrPr+juH/+'
        .'RVhP+vcP/SURnf8AyMsV/jn/AOlM/9k=';

    /**
     * Objet image comme l'éditeur le pose
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function imageObject(string $id, string $uuid, array $changes = []): array
    {
        return array_merge(['id' => $id, 'type' => 'image', 'x' => 100, 'y' => 100, 'width' => 400, 'height' => 300, 'image' => $uuid,], $changes);
    }

    /**
     * Forme comme l'éditeur la pose : un bandeau en bas de la diapositive
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function shapeObject(string $id, array $changes = []): array
    {
        return array_merge([
            'id' => $id, 'type' => 'shape', 'x' => 0, 'y' => 600, 'width' => 1280, 'height' => 120, 'shape' => 'rectangle',
            'color' => '#172b52',
        ], $changes);
    }

    // PNG noir de cette taille, fait par GD
    private static function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }

    // Le JPEG avec un segment EXIF (ordre des octets « MM ») qui ne porte que l'orientation, posé juste après le début du fichier
    private static function withOrientation(string $jpeg, int $orientation): string
    {
        $exif = "Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00\x00\x00\x00\x00";

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    // Un vrai fichier envoyé : son type est lu dans son contenu (finfo), comme en production
    private static function imageFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'slide-image');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
