<?php

namespace App\Support;

// Mise en page des paroles d'une section sur les diapositives du PPTX (KAN-19), reprise telle quelle par l'aperçu de
// l'écran Programme (KAN-5). Décision du cadrage (30 novembre 2026) : la taille de la maquette (50 pt) jusqu'à 4 lignes,
// un texte réduit jusqu'à 8 lignes (44 pt pour 5, 40 pt pour 6, 36 pt pour 7, 32 pt pour 8 : la plus grande taille qui
// tient dans la zone des paroles) ; au-delà, la section continue sur d'autres diapositives, coupée de préférence à une
// ligne vide (entre deux strophes). Toutes les diapositives d'une même section gardent la même taille.
//
// Une ligne trop longue pour la largeur de la diapositive passe à la ligne : elle compte pour plusieurs lignes. Le calcul
// est une estimation (largeur moyenne d'un caractère de Cormorant Garamond), sans mesure de la police.
final class SlideLyrics
{
    // Taille des paroles en points, et nombre de lignes au plus à cette taille
    public const array SIZES = [50 => 4, 44 => 5, 40 => 6, 36 => 7, 32 => 8,];

    // Largeur de la zone des paroles, en points : 1100 px à 96 ppp, sur une diapositive de 1280 px
    private const float TEXT_WIDTH_PT = 825.0;

    // Largeur moyenne d'un caractère de Cormorant Garamond, en part de la taille de la police : 0,385 mesuré sur les
    // paroles de la maquette, arrondi au-dessus pour ne jamais sous-estimer le nombre de lignes
    private const float CHAR_WIDTH_EM = 0.42;

    /**
     * Paroles découpées en diapositives, avec leur taille commune.
     *
     * @return array{size: int, pages: list<list<string>>}
     */
    public static function paginate(?string $text): array
    {
        $lines = self::lines($text);

        foreach (self::SIZES as $size => $maxLines) {
            if (self::visualLines($lines, $size) <= $maxLines) {
                return ['size' => $size, 'pages' => [$lines,]];
            }
        }

        $pages = self::split($lines);

        return ['size' => self::sizeFor($pages), 'pages' => $pages];
    }

    /**
     * Lignes du texte : fins de ligne unifiées, espaces autour retirés, lignes vides consécutives réduites à une seule et
     * retirées au début et à la fin.
     *
     * @return list<string>
     */
    public static function lines(?string $text): array
    {
        $lines = [];

        foreach (preg_split('/\R/u', trim((string) $text)) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' && ($lines === [] || end($lines) === '')) {
                continue;
            }

            $lines[] = $line;
        }

        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return $lines;
    }

    /**
     * Nombre de lignes affichées à cette taille : une ligne vide en compte une, une ligne trop longue plusieurs.
     *
     * @param  list<string>  $lines
     */
    public static function visualLines(array $lines, int $size): int
    {
        return array_sum(array_map(fn (string $line) => self::visualCount($line, $size), $lines));
    }

    private static function visualCount(string $line, int $size): int
    {
        return max(1, (int) ceil(mb_strlen($line) / self::charsPerLine($size)));
    }

    private static function charsPerLine(int $size): int
    {
        return (int) floor(self::TEXT_WIDTH_PT / ($size * self::CHAR_WIDTH_EM));
    }

    /**
     * Section trop longue pour une diapositive : les strophes (séparées par une ligne vide) sont rangées l'une après
     * l'autre tant que la diapositive tient à la plus petite taille ; une strophe trop longue est coupée en parts égales.
     *
     * @param  list<string>  $lines
     * @return list<list<string>>
     */
    private static function split(array $lines): array
    {
        $smallest = array_key_last(self::SIZES);
        $capacity = self::SIZES[$smallest];
        $pages = [];
        $page = [];

        foreach (self::stanzas($lines) as $stanza) {
            foreach (self::splitStanza($stanza, $smallest, $capacity) as $piece) {
                $candidate = $page === [] ? $piece : [...$page, '', ...$piece];

                if (self::visualLines($candidate, $smallest) <= $capacity) {
                    $page = $candidate;

                    continue;
                }

                if ($page !== []) {
                    $pages[] = $page;
                }
                $page = $piece;
            }
        }

        if ($page !== []) {
            $pages[] = $page;
        }

        return $pages;
    }

    /**
     * @param  list<string>  $lines
     * @return list<list<string>>
     */
    private static function stanzas(array $lines): array
    {
        $stanzas = [];
        $stanza = [];

        foreach ($lines as $line) {
            if ($line !== '') {
                $stanza[] = $line;

                continue;
            }

            if ($stanza !== []) {
                $stanzas[] = $stanza;
                $stanza = [];
            }
        }

        if ($stanza !== []) {
            $stanzas[] = $stanza;
        }

        return $stanzas;
    }

    /**
     * Strophe coupée en parts de même longueur, chacune tenant sur une diapositive.
     *
     * @param  list<string>  $stanza
     * @return list<list<string>>
     */
    private static function splitStanza(array $stanza, int $size, int $capacity): array
    {
        $stanza = self::wrapOversizedLines($stanza, $size, $capacity);
        $total = self::visualLines($stanza, $size);

        if ($total <= $capacity) {
            return [$stanza,];
        }

        $target = (int) ceil($total / (int) ceil($total / $capacity));
        $pieces = [];
        $piece = [];
        $count = 0;

        foreach ($stanza as $line) {
            $lineCount = self::visualCount($line, $size);

            if ($piece !== [] && $count + $lineCount > $target) {
                $pieces[] = $piece;
                $piece = [];
                $count = 0;
            }

            $piece[] = $line;
            $count += $lineCount;
        }

        $pieces[] = $piece;

        return $pieces;
    }

    /**
     * Une ligne plus longue qu'une diapositive entière (paragraphe saisi sans retour à la ligne) est coupée entre deux
     * mots, pour que chaque part tienne sur une ligne. La largeur se compte en caractères (`mb_strlen`), comme
     * `visualCount` : `wordwrap`, qui compte en octets, coupait trop tôt les paroles accentuées (revue de la PR). Un mot
     * plus long que la ligne reste entier, sur sa propre ligne.
     *
     * @param  list<string>  $stanza
     * @return list<string>
     */
    private static function wrapOversizedLines(array $stanza, int $size, int $capacity): array
    {
        $width = self::charsPerLine($size);
        $lines = [];

        foreach ($stanza as $line) {
            if (self::visualCount($line, $size) <= $capacity) {
                $lines[] = $line;

                continue;
            }

            $current = '';

            foreach (preg_split('/\s+/u', $line) ?: [] as $word) {
                $candidate = $current === '' ? $word : $current.' '.$word;

                if ($current !== '' && mb_strlen($candidate) > $width) {
                    $lines[] = $current;
                    $candidate = $word;
                }

                $current = $candidate;
            }

            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Plus grande taille à laquelle chaque diapositive de la section tient.
     *
     * @param  list<list<string>>  $pages
     */
    private static function sizeFor(array $pages): int
    {
        foreach (self::SIZES as $size => $maxLines) {
            $fits = array_filter($pages, fn (array $page) => self::visualLines($page, $size) <= $maxLines);

            if (count($fits) === count($pages)) {
                return $size;
            }
        }

        return array_key_last(self::SIZES);
    }
}
