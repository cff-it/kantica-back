<?php

namespace Tests\Unit\Support;

use App\Support\SlideLyrics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Paroles d'une section sur les diapositives (KAN-19) : 50 pt jusqu'à 4 lignes, réduites jusqu'à 8 lignes (44, 40, 36 puis
// 32 pt), découpées au-delà, de préférence entre deux strophes
class SlideLyricsTest extends TestCase
{
    public function test_lines_are_cleaned_up(): void
    {
        $text = "\r\n  Venez, divin Messie,  \r\nSauver nos jours infortunés ;\r\n\r\n\n\nVenez, source de vie,\n\n";

        $this->assertSame(
            ['Venez, divin Messie,', 'Sauver nos jours infortunés ;', '', 'Venez, source de vie,',],
            SlideLyrics::lines($text),
        );
        $this->assertSame([], SlideLyrics::lines(null));
        $this->assertSame([], SlideLyrics::lines(" \n \n"));
    }

    // Refrain de la maquette : quatre lignes, à la taille de la maquette
    public function test_four_short_lines_keep_the_mockup_size(): void
    {
        $text = "Venez, divin Messie,\nSauver nos jours infortunés ;\nVenez, source de vie,\nVenez, venez, venez !";

        $this->assertSame(['size' => 50, 'pages' => [SlideLyrics::lines($text),],], SlideLyrics::paginate($text));
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function lineCounts(): array
    {
        return [
            '1 ligne'  => [1, 50,],
            '4 lignes' => [4, 50,],
            '5 lignes' => [5, 44,],
            '6 lignes' => [6, 40,],
            '7 lignes' => [7, 36,],
            '8 lignes' => [8, 32,],
        ];
    }

    #[DataProvider('lineCounts')]
    public function test_up_to_eight_lines_shrink_on_a_single_slide(int $count, int $size): void
    {
        $layout = SlideLyrics::paginate($this->text($count));

        $this->assertSame($size, $layout['size']);
        $this->assertCount(1, $layout['pages']);
        $this->assertCount($count, $layout['pages'][0]);
    }

    // Une ligne trop longue pour la diapositive passe à la ligne : elle compte pour deux
    public function test_a_long_line_counts_as_several_lines(): void
    {
        $long = str_repeat('a', 45);
        $lines = [$long, 'b', 'c', 'd',];

        $this->assertSame(5, SlideLyrics::visualLines($lines, 50));
        $this->assertSame(5, SlideLyrics::visualLines($lines, 44));
        $this->assertSame(4, SlideLyrics::visualLines($lines, 40));
        $this->assertSame(44, SlideLyrics::paginate(implode("\n", $lines))['size']);
    }

    // Une ligne vide (entre deux strophes) compte pour une ligne
    public function test_a_blank_line_counts_as_a_line(): void
    {
        $this->assertSame(5, SlideLyrics::visualLines(['a', 'b', '', 'c', 'd',], 50));
        $this->assertSame(44, SlideLyrics::paginate("a\nb\n\nc\nd")['size']);
    }

    // Au-delà de 8 lignes, sans strophes : parts égales
    public function test_a_long_stanza_is_split_into_equal_slides(): void
    {
        $layout = SlideLyrics::paginate($this->text(10));

        $this->assertSame(44, $layout['size']);
        $this->assertSame([5, 5,], array_map('count', $layout['pages']));
        $this->assertSame(SlideLyrics::lines($this->text(10)), array_merge(...$layout['pages']));
    }

    // Les strophes ne sont pas coupées : trois strophes de quatre lignes donnent trois diapositives à la taille de la maquette
    public function test_stanzas_go_on_separate_slides(): void
    {
        $text = implode("\n\n", [$this->text(4, 'a'), $this->text(4, 'b'), $this->text(4, 'c'),]);

        $layout = SlideLyrics::paginate($text);

        $this->assertSame(50, $layout['size']);
        $this->assertSame([SlideLyrics::lines($this->text(4, 'a')), SlideLyrics::lines($this->text(4, 'b')), SlideLyrics::lines($this->text(4, 'c')),], $layout['pages']);
    }

    // Deux petites strophes tiennent ensemble sur une diapositive, avec leur ligne vide
    public function test_short_stanzas_share_a_slide(): void
    {
        $text = implode("\n\n", [$this->text(3, 'a'), $this->text(3, 'b'), $this->text(4, 'c'),]);

        $layout = SlideLyrics::paginate($text);

        $this->assertSame(36, $layout['size']);
        $this->assertSame([7, 4,], array_map('count', $layout['pages']));
        $this->assertSame('', $layout['pages'][0][3]);
    }

    // Toutes les diapositives d'une section gardent la même taille, celle de la plus longue
    public function test_all_slides_of_a_section_share_the_same_size(): void
    {
        $text = $this->text(8, 'a')."\n\n".$this->text(2, 'b');

        $layout = SlideLyrics::paginate($text);

        $this->assertSame(32, $layout['size']);
        $this->assertSame([8, 2,], array_map('count', $layout['pages']));
    }

    // Paragraphe saisi sans retour à la ligne : coupé entre deux mots, chaque diapositive tient à 32 pt
    public function test_a_paragraph_without_line_breaks_is_wrapped_between_words(): void
    {
        $words = array_map(fn (int $i) => 'mot'.$i, range(1, 150));
        $text = implode(' ', $words);

        $layout = SlideLyrics::paginate($text);

        $this->assertSame(32, $layout['size']);
        $this->assertGreaterThan(1, count($layout['pages']));
        foreach ($layout['pages'] as $page) {
            $this->assertLessThanOrEqual(8, SlideLyrics::visualLines($page, 32));
        }
        $this->assertSame($words, explode(' ', implode(' ', array_merge(...$layout['pages']))));
    }

    // Paroles accentuées : la largeur se compte en caractères, pas en octets (revue de la PR) ; chaque ligne coupée est
    // remplie jusqu'à la largeur d'une ligne à 32 pt (61 caractères)
    public function test_an_accented_paragraph_is_wrapped_by_characters(): void
    {
        $text = implode(' ', array_fill(0, 200, 'été'));

        $layout = SlideLyrics::paginate($text);
        $lines = array_merge(...$layout['pages']);

        $this->assertSame(32, $layout['size']);
        foreach (array_slice($lines, 0, -1) as $line) {
            $this->assertGreaterThanOrEqual(57, mb_strlen($line));
            $this->assertLessThanOrEqual(61, mb_strlen($line));
        }
        $this->assertSame(200, count(explode(' ', implode(' ', $lines))));
    }

    // Section sans paroles : une diapositive, avec son seul surtitre
    public function test_an_empty_section_still_gives_a_slide(): void
    {
        $this->assertSame(['size' => 50, 'pages' => [[],],], SlideLyrics::paginate(''));
        $this->assertSame(['size' => 50, 'pages' => [[],],], SlideLyrics::paginate(null));
    }

    private function text(int $count, string $prefix = 'Ligne'): string
    {
        return implode("\n", array_map(fn (int $i) => $prefix.' '.$i, range(1, $count)));
    }
}
