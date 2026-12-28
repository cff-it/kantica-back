<?php

namespace Tests\Unit\Support;

use App\Support\DocumentContent;
use App\Support\DocumentHtml;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Contenu d'un document rédigé : seuls les éléments et les styles de l'éditeur sont gardés, et le HTML du PDF en part
class DocumentContentTest extends TestCase
{
    public function test_known_content_is_kept(): void
    {
        $content = self::doc([
            ['type' => 'heading', 'attrs' => ['level' => 2, 'textAlign' => 'center',], 'content' => [self::text('Titre'),],],
            ['type' => 'paragraph', 'content' => [
                self::text('Gras ', [['type' => 'bold',],]),
                self::text('rouge', [
                    ['type' => 'textStyle', 'attrs' => ['color' => '#c62828', 'fontSize' => '14pt',],],
                    ['type' => 'highlight', 'attrs' => ['color' => '#fff59d',],],
                    ['type' => 'link', 'attrs' => ['href' => 'https://exemple.mg/a?b=1&c=2',],],
                ]),
                ['type' => 'hardBreak',],
            ],],
            ['type' => 'orderedList', 'attrs' => ['start' => 3,], 'content' => [
                ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [self::text('Point'),],],],],
            ],],
            ['type' => 'pageBreak',],
        ]);

        $this->assertEquals($content, DocumentContent::clean($content));
    }

    // Styles collés depuis un autre logiciel : convertis quand ils se traduisent, retirés sinon ; le texte reste entier
    public function test_foreign_styles_are_converted_or_removed(): void
    {
        $clean = DocumentContent::clean(self::doc([['type' => 'paragraph', 'attrs' => ['textAlign' => 'start', 'onclick' => 'x',], 'content' => [
            self::text('a', [['type' => 'textStyle', 'attrs' => ['color' => 'rgb(255, 0, 16)', 'fontSize' => '16px', 'fontFamily' => 'Calibri',],],]),
            self::text('b', [['type' => 'textStyle', 'attrs' => ['color' => 'red; position: fixed', 'fontSize' => '900pt',],],]),
            self::text('c', [['type' => 'comment',], ['type' => 'bold',], ['type' => 'bold',],]),
            self::text("d\0e"),
        ],],]));

        $this->assertEquals(self::doc([['type' => 'paragraph', 'content' => [
            self::text('a', [['type' => 'textStyle', 'attrs' => ['color' => '#ff0010', 'fontSize' => '12pt',],],]),
            self::text('b'),
            self::text('c', [['type' => 'bold',],]),
            self::text('de'),
        ],],]), $clean);
    }

    #[DataProvider('unsafeLinks')]
    public function test_an_unsafe_link_is_removed_and_its_text_stays(string $href): void
    {
        $clean = DocumentContent::clean(self::doc([['type' => 'paragraph', 'content' => [
            self::text('ici', [['type' => 'link', 'attrs' => ['href' => $href,],],]),
        ],],]));

        $this->assertSame(['type' => 'text', 'text' => 'ici',], $clean['content'][0]['content'][0]);
    }

    public static function unsafeLinks(): array
    {
        return [
            'javascript' => ['javascript:alert(1)',],
            'data'       => ['data:text/html,<script>1</script>',],
            'relatif'    => ['/api/me',],
            'fichier'    => ['file:///etc/passwd',],
            'ligne'      => ["https://a.mg\njavascript:1",],
        ];
    }

    #[DataProvider('refusedContents')]
    public function test_unknown_or_misplaced_elements_are_refused(array $content): void
    {
        $this->expectException(InvalidArgumentException::class);

        DocumentContent::clean($content);
    }

    public static function refusedContents(): array
    {
        $deep = ['type' => 'paragraph',];

        for ($i = 0; $i < 60; $i++) {
            $deep = ['type' => 'blockquote', 'content' => [$deep,],];
        }

        return [
            'sans racine'        => [['type' => 'paragraph',],],
            'élément inconnu'    => [self::doc([['type' => 'iframe',],]),],
            'texte à la racine'  => [self::doc([self::text('a'),]),],
            'cellule hors table' => [self::doc([['type' => 'tableCell',],]),],
            'contenu illisible'  => [['type' => 'doc', 'content' => 'x',],],
            'texte illisible'    => [self::doc([['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => ['a',],],],],]),],
            'trop profond'       => [self::doc([$deep,]),],
        ];
    }

    public function test_empty_elements_stay_readable_by_the_editor(): void
    {
        $this->assertEquals(self::doc([['type' => 'paragraph',],]), DocumentContent::clean(['type' => 'doc',]));
        $this->assertEquals(self::doc([['type' => 'paragraph',],]), DocumentContent::clean(self::doc([['type' => 'table',],])));
    }

    public function test_a_blank_document_is_recognised(): void
    {
        $this->assertTrue(DocumentContent::isBlank(null));
        $this->assertTrue(DocumentContent::isBlank(self::doc([['type' => 'paragraph', 'content' => [self::text(" \u{A0}"),],], ['type' => 'pageBreak',],])));
        $this->assertFalse(DocumentContent::isBlank(self::doc([['type' => 'paragraph', 'content' => [self::text('0'),],],])));
    }

    public function test_the_html_is_escaped(): void
    {
        $html = DocumentHtml::render(self::doc([
            ['type' => 'heading', 'attrs' => ['level' => 1,], 'content' => [self::text('<script>alert(1)</script>'),],],
            ['type' => 'paragraph', 'attrs' => ['textAlign' => 'right',], 'content' => [
                self::text('lien', [['type' => 'link', 'attrs' => ['href' => 'https://a.mg/"onclick="x',],],]),
            ],],
            ['type' => 'paragraph',],
        ]));

        $this->assertSame(
            '<h2>&lt;script&gt;alert(1)&lt;/script&gt;</h2>'
            .'<p style="text-align: right"><a href="https://a.mg/&quot;onclick=&quot;x">lien</a></p><p>&nbsp;</p>',
            $html,
        );
    }

    private static function doc(array $blocks): array
    {
        return ['type' => 'doc', 'content' => $blocks,];
    }

    private static function text(string $text, array $marks = []): array
    {
        return ['type' => 'text', ...($marks === [] ? [] : ['marks' => $marks,]), 'text' => $text,];
    }
}
