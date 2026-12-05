<?php

namespace App\Support;

use App\Models\MassSlide;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\Drawing\File;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Shape\RichText\Paragraph;
use PhpOffice\PhpPresentation\Slide;
use PhpOffice\PhpPresentation\Slide\Background\Color as BackgroundColor;
use PhpOffice\PhpPresentation\Slide\SlideMaster;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Color;

/**
 * PPTX d'une messe (KAN-19) fait de ses diapositives enregistrées (KAN-128) : les diapositives dans leur ordre, les objets de
 * chacune dans l'ordre d'empilement (le premier dessous). Une zone de texte reprend la position, la taille, la police, la
 * taille de police, le gras, l'italique, la couleur, l'alignement, les capitales, l'espacement des lettres et l'interligne de
 * l'objet (SlideTemplate), un paragraphe par ligne. Format « Grand écran » de PowerPoint (16:9), celui des diapositives :
 * 1280 × 720 px à 96 ppp, positions et tailles en pixels comme les attend PhpPresentation, tailles de police en points.
 *
 * Fond bleu nuit et logo de la CFF sur le masque, dont chaque diapositive hérite : le logo n'est embarqué qu'une fois (revue
 * de la PR de KAN-19). Les polices sont incluses ensuite par PptxFonts, d'après `fonts()` : les seuls styles employés.
 *
 * Placement vertical : le navigateur centre chaque ligne dans son interligne (CSS `line-height`), PowerPoint pose l'espace
 * en plus au-dessus du texte (interligne exact). Chaque zone de texte est décalée de la différence, calculée avec les
 * hauteurs de sa police (FONTS), pour que la première ligne tombe à la même hauteur que dans l'application ; l'interligne
 * exact est arrondi au point (PhpPresentation n'écrit que des points entiers).
 */
final class MassSlideDeck
{
    // 13,333 × 7,5 pouces : le format « Grand écran » de PowerPoint
    private const array SLIDE_SIZE = ['cx' => 12192000, 'cy' => 6858000,];

    private const string BACKGROUND = 'FF172B52';

    private const string DEFAULT_COLOR = 'FFFFFFFF';

    // Un pixel vaut 0,75 point à 96 ppp
    private const float POINTS_PER_PIXEL = 0.75;

    /**
     * Polices de la charte : famille (`pitchFamily`, à empattements ou sans, à chasse variable : PowerPoint s'en sert pour
     * remplacer une police absente), hauteurs au-dessus et au-dessous de la ligne de base à l'écran (`screen`, en part de la
     * taille : celles des fichiers de Fontsource que charge le front, relevées dans Chrome), descente du fichier inclus dans
     * le PPTX (`descent` : tables `hhea` et `OS/2`) et fichier de chaque style dans `resources/fonts`. Source Sans 3 n'a pas
     * les mêmes hauteurs dans les deux fichiers : 1024 et 400 sur 1000 dans la police variable de Fontsource, 1000 et 326
     * dans les fichiers d'Adobe.
     */
    private const array FONTS = [
        SlideTemplate::HEADING_FONT => [
            'pitchFamily' => 0x12,
            'screen'      => ['ascent' => 0.924, 'descent' => 0.287,],
            'descent'     => 0.287,
            'files'       => [
                'regular'    => 'CormorantGaramond-Regular.ttf',
                'bold'       => 'CormorantGaramond-Bold.ttf',
                'italic'     => 'CormorantGaramond-Italic.ttf',
                'boldItalic' => 'CormorantGaramond-BoldItalic.ttf',
            ],
        ],
        SlideTemplate::BODY_FONT => [
            'pitchFamily' => 0x22,
            'screen'      => ['ascent' => 1.024, 'descent' => 0.4,],
            'descent'     => 0.326,
            'files'       => [
                'regular'    => 'SourceSans3-Regular.ttf',
                'bold'       => 'SourceSans3-Bold.ttf',
                'italic'     => 'SourceSans3-It.ttf',
                'boldItalic' => 'SourceSans3-BoldIt.ttf',
            ],
        ],
    ];

    private const array ALIGNMENTS = [
        'left'   => Alignment::HORIZONTAL_LEFT,
        'center' => Alignment::HORIZONTAL_CENTER,
        'right'  => Alignment::HORIZONTAL_RIGHT,
    ];

    private const int LOGO_WIDTH = 104;

    private const int LOGO_RIGHT = 38;

    private const int LOGO_TOP = 29;

    /**
     * @param  list<MassSlide>  $slides  dans leur ordre
     */
    public static function build(?string $title, array $slides): PhpPresentation
    {
        $presentation = new PhpPresentation();
        $presentation->getLayout()->setDocumentLayout(self::SLIDE_SIZE);
        $presentation->getDocumentProperties()
            ->setTitle($title ?? 'Messe')
            ->setCreator('Kantica')
            ->setLastModifiedBy('Kantica');
        self::decorate($presentation->getAllMasterSlides()[0]);

        foreach ($slides as $index => $slide) {
            $page = $index === 0 ? $presentation->getActiveSlide() : $presentation->createSlide();

            foreach ($slide->objects as $object) {
                if (($object['type'] ?? null) === 'text') {
                    self::text($page, $object);
                }
            }
        }

        return $presentation;
    }

    /**
     * Polices à inclure (PptxFonts::embed) : pour chaque police des textes, le fichier des seuls styles employés
     *
     * @param  list<MassSlide>  $slides
     * @return array<string, array{pitchFamily: int, files: array<string, string>}>
     */
    public static function fonts(array $slides): array
    {
        $fonts = [];

        foreach ($slides as $slide) {
            foreach ($slide->objects as $object) {
                if (($object['type'] ?? null) !== 'text') {
                    continue;
                }

                $font = self::fontOf($object);
                $style = self::styleOf($object);
                $fonts[$font]['pitchFamily'] = self::FONTS[$font]['pitchFamily'];
                $fonts[$font]['files'][$style] = resource_path('fonts/'.self::FONTS[$font]['files'][$style]);
            }
        }

        return $fonts;
    }

    // Fond bleu nuit et logo, sur le masque : chaque diapositive en hérite. Sans le fichier du logo (déploiement incomplet),
    // le fond seul plutôt qu'une erreur 500
    private static function decorate(SlideMaster $master): void
    {
        $background = new BackgroundColor();
        $background->setColor(new Color(self::BACKGROUND));
        $master->setBackground($background);

        $path = resource_path('images/logo-cff.png');

        if (!is_file($path)) {
            return;
        }

        $logo = new File();
        $logo->setName('Logo de la CFF')
            ->setDescription('Chorale Francophone de Faravohitra')
            ->setPath($path)
            ->setResizeProportional(true)
            ->setWidth(self::LOGO_WIDTH)
            ->setOffsetX((int) (self::SLIDE_SIZE['cx'] / 9525) - self::LOGO_RIGHT - self::LOGO_WIDTH)
            ->setOffsetY(self::LOGO_TOP);
        $master->addShape($logo);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private static function text(Slide $slide, array $object): void
    {
        $font = self::fontOf($object);
        $size = max(1, (int) round((float) ($object['size'] ?? 0)));
        $lineHeight = (float) ($object['line_height'] ?? 1.0);
        $lineSpacing = max(1, (int) round($size * $lineHeight));

        $box = $slide->createRichTextShape()
            ->setOffsetX((int) round((float) $object['x']))
            ->setOffsetY((int) round((float) $object['y'] + self::verticalShift($font, $size, $lineHeight, $lineSpacing)))
            ->setWidth((int) round((float) $object['width']))
            ->setHeight((int) round((float) $object['height']));
        $box->setInsetLeft(0)->setInsetRight(0)->setInsetTop(0)->setInsetBottom(0)
            ->setAutoFit(RichText::AUTOFIT_NOAUTOFIT);

        $lines = preg_split('/\R/u', (string) ($object['text'] ?? '')) ?: ['',];
        $uppercase = ($object['uppercase'] ?? false) === true;

        foreach ($lines as $index => $line) {
            $paragraph = $index === 0 ? $box->getActiveParagraph() : $box->createParagraph();
            // Lettres posées sur la ligne de base (`fontAlgn`) ; la zone reste ancrée en haut (`anchor` absent, sa valeur par
            // défaut)
            $paragraph->getAlignment()
                ->setHorizontal(self::ALIGNMENTS[$object['align'] ?? 'left'] ?? Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_BASE);
            $paragraph->setLineSpacingMode(Paragraph::LINE_SPACING_MODE_POINT)->setLineSpacing($lineSpacing);

            // Une ligne vide garde sa hauteur
            $run = $paragraph->createTextRun($line === '' ? ' ' : ($uppercase ? mb_strtoupper($line) : $line));
            $run->setLanguage('fr-FR');
            $run->getFont()
                ->setName($font)
                ->setSize($size)
                ->setBold(($object['bold'] ?? false) === true)
                ->setItalic(($object['italic'] ?? false) === true)
                ->setColor(new Color(self::color($object['color'] ?? null)))
                ->setCharacterSpacing((float) ($object['letter_spacing'] ?? 0))
                ->setPitchFamily(self::FONTS[$font]['pitchFamily']);
        }
    }

    // Écart, en pixels, entre la première ligne de base du navigateur (la hauteur de la police centrée dans l'interligne) et
    // celle de PowerPoint (au bas de l'interligne exact, moins la descente du fichier inclus)
    private static function verticalShift(string $font, int $size, float $lineHeight, int $lineSpacing): float
    {
        $ascent = self::FONTS[$font]['screen']['ascent'] * $size;
        $descent = self::FONTS[$font]['screen']['descent'] * $size;
        $browser = ($size * $lineHeight - $ascent - $descent) / 2 + $ascent;
        $powerPoint = $lineSpacing - self::FONTS[$font]['descent'] * $size;

        return ($browser - $powerPoint) / self::POINTS_PER_PIXEL;
    }

    // Une police hors de la charte se dessine en Source Sans 3, comme à l'écran
    private static function fontOf(array $object): string
    {
        $font = $object['font'] ?? null;

        return is_string($font) && isset(self::FONTS[$font]) ? $font : SlideTemplate::BODY_FONT;
    }

    private static function styleOf(array $object): string
    {
        $bold = ($object['bold'] ?? false) === true;
        $italic = ($object['italic'] ?? false) === true;

        return match (true) {
            $bold && $italic => 'boldItalic',
            $bold            => 'bold',
            $italic          => 'italic',
            default          => 'regular',
        };
    }

    // `#e7c766` devient `FFE7C766` ; une couleur mal formée, du blanc
    private static function color(mixed $color): string
    {
        return is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1
            ? 'FF'.strtoupper(substr($color, 1))
            : self::DEFAULT_COLOR;
    }
}
