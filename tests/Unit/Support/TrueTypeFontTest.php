<?php

namespace Tests\Unit\Support;

use App\Support\TrueTypeFont;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// Polices de resources/fonts mises au format EOT, celui des polices incluses dans un PPTX (KAN-128)
class TrueTypeFontTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, int, int}>
     */
    public static function fonts(): array
    {
        return [
            'Cormorant Garamond'             => ['CormorantGaramond-Regular.ttf', 'Cormorant Garamond', 'Regular', 400, 0,],
            'Cormorant Garamond italique'    => ['CormorantGaramond-Italic.ttf', 'Cormorant Garamond', 'Italic', 400, 1,],
            'Cormorant Garamond gras'        => ['CormorantGaramond-Bold.ttf', 'Cormorant Garamond', 'Bold', 700, 0,],
            'Cormorant Garamond gras italique' => ['CormorantGaramond-BoldItalic.ttf', 'Cormorant Garamond', 'Bold Italic', 700, 1,],
            'Source Sans 3'                  => ['SourceSans3-Regular.ttf', 'Source Sans 3', 'Regular', 400, 0,],
            'Source Sans 3 italique'         => ['SourceSans3-It.ttf', 'Source Sans 3', 'Italic', 400, 1,],
            'Source Sans 3 gras'             => ['SourceSans3-Bold.ttf', 'Source Sans 3', 'Bold', 700, 0,],
            'Source Sans 3 gras italique'    => ['SourceSans3-BoldIt.ttf', 'Source Sans 3', 'Bold Italic', 700, 1,],
        ];
    }

    // Le nom de famille est celui des textes du PPTX : PowerPoint y rattache la police incluse
    #[DataProvider('fonts')]
    public function test_each_font_has_the_family_name_of_the_slides(string $file, string $family, string $style, int $weight, int $italic): void
    {
        $font = TrueTypeFont::fromFile(self::path($file));

        $this->assertSame($family, $font->name(1));
        $this->assertSame($style, $font->name(2));
        $this->assertSame($weight === 700, str_contains($style, 'Bold'));
        $this->assertSame($italic === 1, str_contains($style, 'Italic'));
    }

    // En-tête EOT (petit-boutiste) : tailles, version, drapeaux, graisse, italique, droits d'inclusion, nombre magique, noms ;
    // puis le fichier TTF tel quel
    #[DataProvider('fonts')]
    public function test_the_embedded_open_type_header_describes_the_font(string $file, string $family, string $style, int $weight, int $italic): void
    {
        $ttf = (string) file_get_contents(self::path($file));

        $eot = TrueTypeFont::parse($ttf)->toEmbeddedOpenType();

        $header = unpack('VeotSize/VfontDataSize/Vversion/Vflags/a10panose/Ccharset/Citalic/Vweight/vfsType/vmagic', $eot);
        $this->assertSame(strlen($eot), $header['eotSize']);
        $this->assertSame(strlen($ttf), $header['fontDataSize']);
        $this->assertSame(0x00020001, $header['version']);
        $this->assertSame(0, $header['flags']);
        $this->assertSame(1, $header['charset']);
        $this->assertSame($italic, $header['italic']);
        $this->assertSame($weight, $header['weight']);
        // Police installable (fsType 0) : l'inclusion est permise
        $this->assertSame(0, $header['fsType']);
        $this->assertSame(0x504C, $header['magic']);
        // Nom de famille, en UTF-16 petit-boutiste, après les champs fixes et sa longueur (82 octets)
        $length = unpack('v', $eot, 82)[1];
        $this->assertSame($family, mb_convert_encoding(substr($eot, 84, $length), 'UTF-8', 'UTF-16LE'));
        $this->assertSame($ttf, substr($eot, -strlen($ttf)));
    }

    public function test_a_file_that_is_not_a_truetype_font_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Police TrueType attendue.');

        TrueTypeFont::parse("wOFF\0\1\0\0".str_repeat("\0", 40));
    }

    public function test_a_truncated_font_is_refused(): void
    {
        $ttf = (string) file_get_contents(self::path('CormorantGaramond-Regular.ttf'));

        $this->expectException(RuntimeException::class);

        TrueTypeFont::parse(substr($ttf, 0, 2000));
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Police illisible');

        TrueTypeFont::fromFile(self::path('Absente.ttf'));
    }

    private static function path(string $file): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/'.$file;
    }
}
