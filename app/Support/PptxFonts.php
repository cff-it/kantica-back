<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use RuntimeException;
use ZipArchive;

/**
 * Polices incluses dans un PPTX déjà écrit (KAN-128), PhpPresentation ne sachant pas le faire, au format de PowerPoint
 * (« Incorporer les polices dans le fichier ») : chaque style devient `ppt/fonts/fontN.fntdata` (EOT, TrueTypeFont), relié à
 * `ppt/presentation.xml` (relation `font`) et déclaré dans sa liste `p:embeddedFontLst`, avec `embedTrueTypeFonts="1"`. Un
 * fichier de police absent est sauté (déploiement incomplet) : le PPTX reste valable, PowerPoint remplace la police comme
 * avant KAN-128, d'après sa famille (`pitchFamily`).
 */
final class PptxFonts
{
    // Styles d'une famille, dans l'ordre de `p:embeddedFont`
    public const array STYLES = ['regular', 'bold', 'italic', 'boldItalic',];

    private const string NS_PRESENTATION = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const string NS_RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string NS_PACKAGE_RELATIONSHIPS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const string NS_CONTENT_TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private const string FONT_RELATIONSHIP = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/font';

    // Éléments de `p:presentation` qui suivent `p:embeddedFontLst` (ordre du schéma)
    private const array FOLLOWING = ['custShowLst', 'photoAlbum', 'custDataLst', 'kinsoku', 'defaultTextStyle', 'modifyVerifier', 'extLst',];

    /**
     * @param  array<string, array{pitchFamily: int, files: array<string, string>}>  $families  par nom de famille (celui des
     *         textes), sa famille de police et le fichier TTF de chaque style employé (`regular`, `bold`, `italic`,
     *         `boldItalic`)
     */
    public static function embed(string $path, array $families): void
    {
        $fonts = self::readable($families);

        if ($fonts === []) {
            return;
        }

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('PPTX illisible : polices non incluses.');
        }

        $types = self::document($zip, '[Content_Types].xml');
        $relationships = self::document($zip, 'ppt/_rels/presentation.xml.rels');
        $presentation = self::document($zip, 'ppt/presentation.xml');

        self::declareContentType($types);
        $root = $presentation->documentElement;
        $list = $presentation->createElementNS(self::NS_PRESENTATION, 'p:embeddedFontLst');
        // Rattachée d'abord : les `r:id` reprennent l'espace de noms déclaré par la racine, sans le redéclarer
        $root->insertBefore($list, self::firstFollowing($root));
        $number = 0;

        foreach ($fonts as $typeface => $family) {
            $embedded = $presentation->createElementNS(self::NS_PRESENTATION, 'p:embeddedFont');
            $list->appendChild($embedded);
            $font = $presentation->createElementNS(self::NS_PRESENTATION, 'p:font');
            $font->setAttribute('typeface', $typeface);
            $panose = reset($family['fonts'])->panose();

            // Classification inconnue (que des zéros) : rien plutôt qu'une valeur sans information
            if (trim($panose, '0') !== '') {
                $font->setAttribute('panose', $panose);
            }

            $font->setAttribute('pitchFamily', (string) $family['pitchFamily']);
            $font->setAttribute('charset', '0');
            $embedded->appendChild($font);

            foreach ($family['fonts'] as $style => $ttf) {
                $number++;
                $id = "rIdKanticaFont{$number}";
                $zip->addFromString("ppt/fonts/font{$number}.fntdata", $ttf->toEmbeddedOpenType());

                $relationship = $relationships->createElementNS(self::NS_PACKAGE_RELATIONSHIPS, 'Relationship');
                $relationship->setAttribute('Id', $id);
                $relationship->setAttribute('Type', self::FONT_RELATIONSHIP);
                $relationship->setAttribute('Target', "fonts/font{$number}.fntdata");
                $relationships->documentElement->appendChild($relationship);

                $reference = $presentation->createElementNS(self::NS_PRESENTATION, "p:{$style}");
                $embedded->appendChild($reference);
                $reference->setAttributeNS(self::NS_RELATIONSHIPS, 'r:id', $id);
            }
        }

        $root->setAttribute('embedTrueTypeFonts', '1');

        $zip->addFromString('[Content_Types].xml', (string) $types->saveXML());
        $zip->addFromString('ppt/_rels/presentation.xml.rels', (string) $relationships->saveXML());
        $zip->addFromString('ppt/presentation.xml', (string) $presentation->saveXML());

        if (!$zip->close()) {
            throw new RuntimeException('PPTX non réécrit : polices non incluses.');
        }
    }

    /**
     * Polices lisibles de chaque famille, dans l'ordre des styles ; une famille sans aucune est retirée
     *
     * @param  array<string, array{pitchFamily: int, files: array<string, string>}>  $families
     * @return array<string, array{pitchFamily: int, fonts: non-empty-array<string, TrueTypeFont>}>
     */
    private static function readable(array $families): array
    {
        $readable = [];

        foreach ($families as $typeface => $family) {
            $fonts = [];

            foreach (self::STYLES as $style) {
                $file = $family['files'][$style] ?? null;

                if ($file !== null && is_file($file)) {
                    $fonts[$style] = TrueTypeFont::fromFile($file);
                }
            }

            if ($fonts !== []) {
                $readable[$typeface] = ['pitchFamily' => $family['pitchFamily'], 'fonts' => $fonts,];
            }
        }

        return $readable;
    }

    private static function document(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        $document = new DOMDocument();

        if ($xml === false || !$document->loadXML($xml)) {
            throw new RuntimeException("{$name} illisible : polices non incluses.");
        }

        return $document;
    }

    // Type des fichiers `.fntdata`, déclaré une fois
    private static function declareContentType(DOMDocument $types): void
    {
        foreach ($types->getElementsByTagNameNS(self::NS_CONTENT_TYPES, 'Default') as $default) {
            if (strtolower($default->getAttribute('Extension')) === 'fntdata') {
                return;
            }
        }

        $default = $types->createElementNS(self::NS_CONTENT_TYPES, 'Default');
        $default->setAttribute('Extension', 'fntdata');
        $default->setAttribute('ContentType', 'application/x-fontdata');
        $types->documentElement->insertBefore($default, $types->documentElement->firstChild);
    }

    private static function firstFollowing(DOMElement $root): ?DOMElement
    {
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === self::NS_PRESENTATION && in_array($child->localName, self::FOLLOWING, true)) {
                return $child;
            }
        }

        return null;
    }
}
