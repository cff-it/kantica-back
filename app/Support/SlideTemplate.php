<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramSlideDTO;

/**
 * Contenu d'une diapositive enregistrée (KAN-124) : la liste de ses objets, dans l'ordre d'empilement (le premier dessous).
 * Positions et tailles en pixels d'une diapositive de 1280 × 720 (format 16:9 « Grand écran » de PowerPoint à 96 ppp, celui
 * du PPTX), tailles de police en points.
 *
 * Une zone de texte (`type` « text ») : `id` (unique dans la diapositive), `x`, `y`, `width`, `height`, `text` (lignes séparées
 * par « \n », une ligne vide comprise) et **un seul style** pour toute la zone (décision du cadrage) : `font` (Cormorant
 * Garamond ou Source Sans 3, les deux polices de la charte), `size`, `bold`, `italic`, `color` (`#rrggbb`), `align` (left,
 * center, right), `uppercase`, `letter_spacing` (en points) et `line_height` (interligne, en multiple de la taille).
 *
 * Une image (`type` « image », KAN-127) : `id`, `x`, `y`, `width`, `height` et `image`, l'UUID d'une image envoyée pour la
 * messe (`mass_slide_images`), montrée entière dans son cadre (« contain »). Une forme (`type` « shape ») : `id`, `x`, `y`,
 * `width`, `height`, `shape` (`rectangle` ou `ellipse`) et `color` (`#rrggbb`, remplissage plein, sans contour).
 *
 * Une diapositive générée suit le gabarit du PPTX de KAN-19 : surtitre doré en capitales, paroles en Cormorant Garamond
 * blanc ; le fond bleu nuit et le logo restent ceux du masque, communs à toutes les diapositives. Les positions sont celles de
 * l'aperçu du front, relevées sur la maquette (surtitre à 154 px du haut) : le dessin de l'écran fait foi, et le PPTX
 * (MassSlideDeck, KAN-128) décale chaque zone de texte pour que ses lignes tombent à la même hauteur qu'à l'écran.
 */
final class SlideTemplate
{
    public const int WIDTH = 1280;

    public const int HEIGHT = 720;

    public const string HEADING_FONT = 'Cormorant Garamond';

    public const string BODY_FONT = 'Source Sans 3';

    /** @var list<string> */
    public const array FONTS = [self::HEADING_FONT, self::BODY_FONT,];

    /** @var list<string> */
    public const array SHAPES = ['rectangle', 'ellipse',];

    private const int MARGIN_LEFT = 90;

    private const int TEXT_WIDTH = 1100;

    /**
     * Objets d'une diapositive générée d'après une diapositive du programme : le surtitre (« Chant d'entrée · Refrain », mis
     * en capitales à l'affichage) et les paroles, à la taille choisie par SlideLyrics
     *
     * @return list<array<string, mixed>>
     */
    public static function objects(MassProgramSlideDTO $slide): array
    {
        return [
            [
                'id'             => 'label',
                'type'           => 'text',
                'x'              => self::MARGIN_LEFT,
                'y'              => 154,
                'width'          => self::TEXT_WIDTH,
                'height'         => 50,
                'text'           => $slide->label,
                'font'           => self::BODY_FONT,
                'size'           => 20,
                'bold'           => true,
                'italic'         => false,
                'color'          => '#e7c766',
                'align'          => 'left',
                'uppercase'      => true,
                'letter_spacing' => 2,
                'line_height'    => 1.0,
            ],
            [
                'id'             => 'lyrics',
                'type'           => 'text',
                'x'              => self::MARGIN_LEFT,
                'y'              => 215,
                'width'          => self::TEXT_WIDTH,
                'height'         => 465,
                'text'           => implode("\n", $slide->lines),
                'font'           => self::HEADING_FONT,
                'size'           => $slide->fontSize,
                'bold'           => false,
                'italic'         => false,
                'color'          => '#ffffff',
                'align'          => 'left',
                'uppercase'      => false,
                'letter_spacing' => 0,
                // Interligne de la maquette : 89 px pour 67 px de texte
                'line_height'    => 1.335,
            ],
        ];
    }

    // Empreinte du texte généré (surtitre, lignes, taille) : elle change dès que la messe change ce que la diapositive montre
    public static function fingerprint(MassProgramSlideDTO $slide): string
    {
        return sha1(json_encode([$slide->label, $slide->lines, $slide->fontSize,], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Forme enregistrée d'une liste d'objets (KAN-125 : objets reçus de l'éditeur ; KAN-126 : objets d'une diapositive
     * ajoutée ; validés par ValidatesSlideObjects) : les clés de son type dans l'ordre du gabarit, rien d'autre ; un texte vide
     * (`null`) devient « », ses fins de ligne « \n » ; couleur et UUID de l'image en minuscules ; un nombre entier reste
     * entier (JSON ne distingue pas `1.0` de `1`). Deux listes de même contenu ont la même forme : une diapositive générée qui
     * revient à son gabarit n'est plus retouchée
     *
     * @param  list<array<string, mixed>>  $objects
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $objects): array
    {
        return array_map(fn (array $object) => match ($object['type']) {
            'image' => [
                ...self::frame($object, 'image'),
                'image' => strtolower((string) $object['image']),
            ],
            'shape' => [
                ...self::frame($object, 'shape'),
                'shape' => (string) $object['shape'],
                'color' => strtolower((string) $object['color']),
            ],
            default => [
                ...self::frame($object, 'text'),
                'text'           => preg_replace('/\r\n?/', "\n", (string) ($object['text'] ?? '')),
                'font'           => (string) $object['font'],
                'size'           => self::number($object['size']),
                'bold'           => $object['bold'] === true,
                'italic'         => $object['italic'] === true,
                'color'          => strtolower((string) $object['color']),
                'align'          => (string) $object['align'],
                'uppercase'      => $object['uppercase'] === true,
                'letter_spacing' => self::number($object['letter_spacing']),
                'line_height'    => self::number($object['line_height']),
            ],
        }, array_values($objects));
    }

    /**
     * Un objet tient dans la diapositive : il commence dans le cadre, ne déborde ni à droite ni en bas, et mesure au moins un
     * pixel dans chaque sens
     *
     * @param  array<string, mixed>  $object
     */
    public static function fits(array $object): bool
    {
        foreach (['x', 'y', 'width', 'height',] as $key) {
            if (!is_int($object[$key] ?? null) && !is_float($object[$key] ?? null)) {
                return false;
            }
        }

        return $object['x'] >= 0 && $object['y'] >= 0 && $object['width'] >= 1 && $object['height'] >= 1
            && $object['x'] + $object['width'] <= self::WIDTH
            && $object['y'] + $object['height'] <= self::HEIGHT;
    }

    /**
     * Clés communes à tous les objets : identifiant, type, cadre
     *
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private static function frame(array $object, string $type): array
    {
        return [
            'id'     => (string) $object['id'],
            'type'   => $type,
            'x'      => self::number($object['x']),
            'y'      => self::number($object['y']),
            'width'  => self::number($object['width']),
            'height' => self::number($object['height']),
        ];
    }

    // `1.0` devient `1` ; un nombre à virgule reste tel quel
    private static function number(int|float $value): int|float
    {
        return is_float($value) && floor($value) === $value && abs($value) < 2 ** 53 ? (int) $value : $value;
    }
}
