<?php

namespace Tests\Unit\Support;

use App\Support\PptxFonts;
use App\Support\TrueTypeFont;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

// Polices incluses après coup dans un PPTX écrit par PhpPresentation, au format de PowerPoint (KAN-128)
class PptxFontsTest extends TestCase
{
    private const string NS_RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = (string) tempnam(sys_get_temp_dir(), 'kantica-pptx-test-');
        IOFactory::createWriter(new PhpPresentation(), 'PowerPoint2007')->save($this->path);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    // Une entrée par famille, ses styles dans l'ordre du schéma (quel que soit l'ordre reçu), chacun relié à son fichier EOT ;
    // la liste entre `p:notesSz` et `p:defaultTextStyle`, à la place que lui donne le schéma de `p:presentation`
    public function test_each_style_is_embedded_where_powerpoint_reads_it(): void
    {
        PptxFonts::embed($this->path, [
            'Cormorant Garamond' => ['pitchFamily' => 0x12, 'files' => [
                'italic'  => self::font('CormorantGaramond-Italic.ttf'),
                'regular' => self::font('CormorantGaramond-Regular.ttf'),
            ],],
            'Source Sans 3' => ['pitchFamily' => 0x22, 'files' => ['bold' => self::font('SourceSans3-Bold.ttf'),],],
        ]);

        $presentation = $this->xpath('ppt/presentation.xml');
        $root = $presentation->document->documentElement;
        $this->assertSame('1', $root->getAttribute('embedTrueTypeFonts'));
        $this->assertSame(
            ['sldMasterIdLst', 'sldIdLst', 'sldSz', 'notesSz', 'embeddedFontLst', 'defaultTextStyle',],
            array_map(fn (DOMElement $child) => $child->localName, self::elements($root)),
        );

        $families = [];

        foreach ($presentation->query('/p:presentation/p:embeddedFontLst/p:embeddedFont') as $embedded) {
            [$font, $styles] = [self::elements($embedded)[0], array_slice(self::elements($embedded), 1),];
            $families[] = [
                'typeface'    => $font->getAttribute('typeface'),
                'panose'      => $font->hasAttribute('panose') ? $font->getAttribute('panose') : null,
                'pitchFamily' => $font->getAttribute('pitchFamily'),
                'charset'     => $font->getAttribute('charset'),
                'styles'      => array_combine(
                    array_map(fn (DOMElement $style) => $style->localName, $styles),
                    array_map(fn (DOMElement $style) => $style->getAttributeNS(self::NS_RELATIONSHIPS, 'id'), $styles),
                ),
            ];
        }

        // Cormorant Garamond ne déclare pas sa classification PANOSE (que des zéros) : pas d'attribut plutôt qu'une valeur vide
        $this->assertSame([
            ['typeface' => 'Cormorant Garamond', 'panose' => null, 'pitchFamily' => '18', 'charset' => '0', 'styles' => ['regular' => 'rIdKanticaFont1', 'italic' => 'rIdKanticaFont2',],],
            ['typeface' => 'Source Sans 3', 'panose' => '020B0803030403020204', 'pitchFamily' => '34', 'charset' => '0', 'styles' => ['bold' => 'rIdKanticaFont3',],],
        ], $families);

        $relationships = $this->xpath('ppt/_rels/presentation.xml.rels');
        $zip = $this->zip();

        foreach (['CormorantGaramond-Regular.ttf', 'CormorantGaramond-Italic.ttf', 'SourceSans3-Bold.ttf',] as $index => $file) {
            $number = $index + 1;
            $relationship = $relationships->query("/rel:Relationships/rel:Relationship[@Id='rIdKanticaFont{$number}']");
            $this->assertCount(1, $relationship);
            $this->assertSame(self::NS_RELATIONSHIPS.'/font', $relationship->item(0)->getAttribute('Type'));
            $this->assertSame("fonts/font{$number}.fntdata", $relationship->item(0)->getAttribute('Target'));
            $this->assertSame(TrueTypeFont::fromFile(self::font($file))->toEmbeddedOpenType(), $zip->getFromName("ppt/fonts/font{$number}.fntdata"));
        }

        // Le reste du fichier est intact : relations d'origine, diapositive
        $this->assertCount(3, $relationships->query("/rel:Relationships/rel:Relationship[starts-with(@Id, 'rIdKanticaFont')]"));
        $this->assertGreaterThan(3, $relationships->query('/rel:Relationships/rel:Relationship')->length);
        $this->assertNotFalse($zip->getFromName('ppt/slides/slide1.xml'));

        $types = $this->xpath('[Content_Types].xml');
        $this->assertSame('application/x-fontdata', $types->evaluate("string(/ct:Types/ct:Default[@Extension='fntdata']/@ContentType)"));

        // `r:id` reprend l'espace de noms déclaré par la racine, sans le redéclarer sur chaque style
        $this->assertSame(1, substr_count((string) $zip->getFromName('ppt/presentation.xml'), 'xmlns:r='));
    }

    // Un fichier absent (déploiement incomplet) est sauté : les autres styles sont inclus
    public function test_a_missing_font_file_is_skipped(): void
    {
        PptxFonts::embed($this->path, [
            'Source Sans 3' => ['pitchFamily' => 0x22, 'files' => [
                'regular' => self::font('SourceSans3-Regular.ttf'),
                'bold'    => self::font('Absente-Bold.ttf'),
            ],],
            'Cormorant Garamond' => ['pitchFamily' => 0x12, 'files' => ['regular' => self::font('Absente.ttf'),],],
        ]);

        $presentation = $this->xpath('ppt/presentation.xml');
        $this->assertSame(['Source Sans 3',], array_map(
            fn (DOMElement $font) => $font->getAttribute('typeface'),
            iterator_to_array($presentation->query('//p:embeddedFont/p:font')),
        ));
        $this->assertCount(1, $presentation->query('//p:embeddedFont/p:regular'));
        $this->assertCount(0, $presentation->query('//p:embeddedFont/p:bold'));
        $this->assertNotFalse($this->zip()->getFromName('ppt/fonts/font1.fntdata'));
        $this->assertFalse($this->zip()->getFromName('ppt/fonts/font2.fntdata'));
    }

    // Aucune police lisible : le fichier n'est pas réécrit, PowerPoint remplace les polices comme avant KAN-128
    public function test_nothing_to_embed_leaves_the_file_untouched(): void
    {
        $before = hash_file('sha256', $this->path);

        PptxFonts::embed($this->path, []);
        PptxFonts::embed($this->path, ['Source Sans 3' => ['pitchFamily' => 0x22, 'files' => ['regular' => self::font('Absente.ttf'),],],]);

        $this->assertSame($before, hash_file('sha256', $this->path));
    }

    // Le type des fichiers `.fntdata` n'est déclaré qu'une fois, même s'il l'était déjà
    public function test_the_font_content_type_is_declared_once(): void
    {
        $zip = $this->zip();
        $types = (string) $zip->getFromName('[Content_Types].xml');
        $zip->addFromString('[Content_Types].xml', (string) preg_replace('/<Default /', '<Default Extension="FNTDATA" ContentType="application/x-fontdata"/><Default ', $types, 1));
        $zip->close();
        $this->assertCount(1, $this->xpath('[Content_Types].xml')->query("/ct:Types/ct:Default[@Extension = 'FNTDATA']"));

        PptxFonts::embed($this->path, ['Source Sans 3' => ['pitchFamily' => 0x22, 'files' => ['regular' => self::font('SourceSans3-Regular.ttf'),],],]);

        $this->assertCount(1, $this->xpath('[Content_Types].xml')->query("/ct:Types/ct:Default[translate(@Extension, 'FNTDA', 'fntda') = 'fntdata']"));
    }

    public function test_a_file_that_is_not_a_pptx_is_refused(): void
    {
        file_put_contents($this->path, 'Pas un PPTX');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PPTX illisible : polices non incluses.');

        PptxFonts::embed($this->path, ['Source Sans 3' => ['pitchFamily' => 0x22, 'files' => ['regular' => self::font('SourceSans3-Regular.ttf'),],],]);
    }

    private function zip(): ZipArchive
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->path));

        return $zip;
    }

    private function xpath(string $name): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string) $this->zip()->getFromName($name)));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('p', 'http://schemas.openxmlformats.org/presentationml/2006/main');
        $xpath->registerNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');
        $xpath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');

        return $xpath;
    }

    /**
     * @return list<DOMElement>
     */
    private static function elements(DOMElement $parent): array
    {
        return array_values(array_filter(iterator_to_array($parent->childNodes), fn ($node) => $node instanceof DOMElement));
    }

    private static function font(string $file): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/'.$file;
    }
}
