<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\Drawing\File;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Shape\RichText\Paragraph;
use PhpOffice\PhpPresentation\Slide;
use PhpOffice\PhpPresentation\Slide\Background\Color as BackgroundColor;
use PhpOffice\PhpPresentation\Slide\SlideMaster;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Font;

/**
 * Gabarit du PPTX d'une messe (KAN-19), relevé sur l'aperçu de la 1re diapositive de la maquette
 * (05-Messes-et-PPTX/web/04-Previsualisation-PPTX) : format 16:9 de PowerPoint (1280 × 720 px à 96 ppp), fond bleu nuit,
 * surtitre doré en capitales (« ENTRÉE · REFRAIN »), paroles en Cormorant Garamond blanc, logo de la CFF en haut à droite.
 * Positions et tailles en pixels de la diapositive, comme les attend PhpPresentation.
 *
 * Le fond et le logo sont posés sur le masque des diapositives, dont chacune hérite : le logo n'est embarqué qu'une fois
 * dans le fichier (posé sur chaque diapositive, il l'était autant de fois qu'il y a de diapositives, revue de la PR).
 *
 * Les polices ne sont pas incluses dans le fichier (PhpPresentation ne sait pas les embarquer) : Cormorant Garamond et
 * Source Sans 3, gratuites, doivent être installées sur l'ordinateur qui projette, sinon PowerPoint les remplace par une
 * police à empattements (paroles) et une police sans empattements (surtitre), grâce à leur famille (`pitchFamily`).
 */
final class MassSlideDeck
{
    // 13,333 × 7,5 pouces : le format « Grand écran » de PowerPoint
    private const array SLIDE_SIZE = ['cx' => 12192000, 'cy' => 6858000,];

    private const string BACKGROUND = 'FF172B52';

    private const string LABEL_COLOR = 'FFE7C766';

    private const string LYRICS_COLOR = 'FFFFFFFF';

    private const string LYRICS_FONT = 'Cormorant Garamond';

    private const string LABEL_FONT = 'Source Sans 3';

    // Famille de police (`pitchFamily`) : à empattements (roman) ou sans (swiss), à chasse variable
    private const int PITCH_ROMAN = 0x12;

    private const int PITCH_SWISS = 0x22;

    private const int MARGIN_LEFT = 90;

    private const int TEXT_WIDTH = 1100;

    private const int LABEL_TOP = 152;

    private const int LABEL_SIZE = 20;

    private const float LABEL_SPACING = 2.0;

    private const int LYRICS_TOP = 215;

    private const int LYRICS_HEIGHT = 465;

    // Interligne des paroles : 89 px pour 67 px de texte sur la maquette
    private const float LINE_HEIGHT = 1.335;

    private const int LOGO_WIDTH = 104;

    private const int LOGO_RIGHT = 38;

    private const int LOGO_TOP = 29;

    public static function build(MassProgramDTO $program): PhpPresentation
    {
        $presentation = new PhpPresentation();
        $presentation->getLayout()->setDocumentLayout(self::SLIDE_SIZE);
        $presentation->getDocumentProperties()
            ->setTitle($program->mass->liturgical_name ?? 'Messe')
            ->setCreator('Kantica')
            ->setLastModifiedBy('Kantica');
        self::decorate($presentation->getAllMasterSlides()[0]);

        foreach ($program->slides as $index => $slide) {
            self::fill($index === 0 ? $presentation->getActiveSlide() : $presentation->createSlide(), $slide);
        }

        return $presentation;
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

    private static function fill(Slide $slide, MassProgramSlideDTO $content): void
    {
        $label = self::textBox($slide, self::LABEL_TOP, 50);
        self::run(
            $label->getActiveParagraph(),
            mb_strtoupper($content->label),
            self::LABEL_FONT,
            self::LABEL_SIZE,
            self::LABEL_COLOR,
            self::PITCH_SWISS,
        )->setBold(true)->setCharacterSpacing(self::LABEL_SPACING);

        $lyrics = self::textBox($slide, self::LYRICS_TOP, self::LYRICS_HEIGHT);

        foreach ($content->lines as $index => $line) {
            $paragraph = $index === 0 ? $lyrics->getActiveParagraph() : $lyrics->createParagraph();
            $paragraph->setLineSpacingMode(Paragraph::LINE_SPACING_MODE_POINT)
                ->setLineSpacing((int) round($content->fontSize * self::LINE_HEIGHT));
            // Une ligne vide garde la hauteur d'une ligne de paroles
            self::run($paragraph, $line === '' ? ' ' : $line, self::LYRICS_FONT, $content->fontSize, self::LYRICS_COLOR, self::PITCH_ROMAN);
        }
    }

    private static function textBox(Slide $slide, int $top, int $height): RichText
    {
        $box = $slide->createRichTextShape()
            ->setOffsetX(self::MARGIN_LEFT)
            ->setOffsetY($top)
            ->setWidth(self::TEXT_WIDTH)
            ->setHeight($height);
        $box->setInsetLeft(0)->setInsetRight(0)->setInsetTop(0)->setInsetBottom(0)
            ->setAutoFit(RichText::AUTOFIT_NOAUTOFIT);
        $box->getActiveParagraph()->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP);

        return $box;
    }

    private static function run(Paragraph $paragraph, string $text, string $font, int $size, string $color, int $pitchFamily): Font
    {
        $paragraph->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_TOP);

        $run = $paragraph->createTextRun($text);
        $run->setLanguage('fr-FR');

        return $run->getFont()
            ->setName($font)
            ->setSize($size)
            ->setColor(new Color($color))
            ->setPitchFamily($pitchFamily);
    }
}
