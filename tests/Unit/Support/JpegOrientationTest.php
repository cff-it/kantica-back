<?php

namespace Tests\Unit\Support;

use App\Support\JpegOrientation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Orientation EXIF d'un JPEG (KAN-127) : lue et remise à 1 sur les octets du fichier, sans l'extension exif ni GD
class JpegOrientationTest extends TestCase
{
    private const string SOI = "\xFF\xD8";

    // Début de l'image compressée, puis fin du fichier
    private const string SCAN = "\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\xAA\xBB\xFF\xD9";

    public function test_the_orientation_is_read_in_both_byte_orders(): void
    {
        $this->assertSame(6, JpegOrientation::read(self::SOI.self::exif(6, true).self::SCAN));
        $this->assertSame(8, JpegOrientation::read(self::SOI.self::exif(8, false).self::SCAN));
    }

    // Un segment JFIF, un segment XMP (APP1 lui aussi) ou un octet de remplissage avant l'EXIF ne le cachent pas
    public function test_other_segments_before_the_exif_are_skipped(): void
    {
        $jfif = "\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";
        $xmp = "\xFF\xE1".pack('n', 2 + 29 + 4)."http://ns.adobe.com/xap/1.0/\x00<x/>";

        $this->assertSame(3, JpegOrientation::read(self::SOI.$jfif.$xmp.self::exif(3, true).self::SCAN));
        $this->assertSame(5, JpegOrientation::read(self::SOI."\xFF".self::exif(5, false).self::SCAN));
    }

    // Sans orientation lisible : 1, et la remise à 1 ne change rien
    #[DataProvider('withoutOrientation')]
    public function test_without_a_readable_orientation_it_is_1(string $bytes): void
    {
        $this->assertSame(1, JpegOrientation::read($bytes));
        $this->assertSame($bytes, JpegOrientation::reset($bytes));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function withoutOrientation(): array
    {
        $exif = self::exif(6, true);

        return [
            'fichier vide'               => ['',],
            'PNG'                        => ["\x89PNG\r\n\x1a\n\x00\x00\x00\x0DIHDR",],
            'JPEG sans EXIF'             => [self::SOI.self::SCAN,],
            'EXIF sans orientation'      => [self::SOI.self::exif(6, true, tag: 0x0110).self::SCAN,],
            'orientation de type LONG'   => [self::SOI.self::exif(6, true, type: 4).self::SCAN,],
            'segment tronqué'            => [self::SOI.substr($exif, 0, 20),],
            'longueur trop grande'       => [self::SOI."\xFF\xE1\xFF\xFF".substr($exif, 4).self::SCAN,],
            'répertoire hors du segment' => [self::SOI.self::exif(6, true, directory: 0xFFFF).self::SCAN,],
            'EXIF après l\'image'        => [self::SOI.self::SCAN.$exif,],
        ];
    }

    // Une valeur hors de 1 à 8 se lit 1 ; la remise à 1 l'écrit
    public function test_an_orientation_out_of_range_is_read_as_1(): void
    {
        foreach ([0, 9,] as $value) {
            $jpeg = self::SOI.self::exif($value, true).self::SCAN;

            $this->assertSame(1, JpegOrientation::read($jpeg));
            $this->assertSame(self::SOI.self::exif(1, true).self::SCAN, JpegOrientation::reset($jpeg));
        }
    }

    // Remise à 1 : les mêmes octets, sauf la valeur de l'orientation, dans les deux ordres
    public function test_reset_sets_the_orientation_to_1(): void
    {
        foreach ([true, false,] as $bigEndian) {
            $reset = JpegOrientation::reset(self::SOI.self::exif(6, $bigEndian).self::SCAN);

            $this->assertSame(self::SOI.self::exif(1, $bigEndian).self::SCAN, $reset);
            $this->assertSame(1, JpegOrientation::read($reset));
        }
    }

    // Un quart de tour (5 à 8) échange la largeur et la hauteur affichées
    public function test_quarter_turns_swap_the_sides(): void
    {
        $this->assertSame(
            [false, false, false, false, true, true, true, true,],
            array_map(JpegOrientation::swapsSides(...), range(1, 8)),
        );
    }

    // Segment APP1 EXIF dont le premier répertoire ne porte qu'une étiquette (l'orientation par défaut)
    private static function exif(int $value, bool $bigEndian, int $tag = 0x0112, int $type = 3, int $directory = 8): string
    {
        $short = fn (int $number) => pack($bigEndian ? 'n' : 'v', $number);
        $long = fn (int $number) => pack($bigEndian ? 'N' : 'V', $number);
        $tiff = ($bigEndian ? 'MM' : 'II').$short(42).$long($directory)
            .$short(1).$short($tag).$short($type).$long(1).$short($value)."\x00\x00"
            .$long(0);
        $body = "Exif\x00\x00".$tiff;

        return "\xFF\xE1".pack('n', strlen($body) + 2).$body;
    }
}
