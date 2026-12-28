<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Contenu d'un document rédigé : le JSON de l'éditeur du front (TipTap). Le back n'accepte que les éléments et les styles
 * ci-dessous, chacun à sa place, et ne garde que leurs attributs connus : rien d'autre n'est enregistré, renvoyé ni imprimé.
 *
 * - Un élément inconnu ou mal placé est refusé (InvalidArgumentException, rendue en 422) : le perdre en silence amputerait le
 *   document.
 * - Un style ou un attribut inconnu ou invalide est retiré : un collage depuis Word en apporte beaucoup, sans perte de texte.
 */
final class DocumentContent
{
    private const array BLOCKS = [
        'paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'horizontalRule', 'pageBreak', 'table',
    ];

    // Contenu permis de chaque élément ; une liste vide : aucun
    private const array CHILDREN = [
        'doc'            => self::BLOCKS,
        'paragraph'      => ['text', 'hardBreak',],
        'heading'        => ['text', 'hardBreak',],
        'bulletList'     => ['listItem',],
        'orderedList'    => ['listItem',],
        'listItem'       => self::BLOCKS,
        'blockquote'     => self::BLOCKS,
        'table'          => ['tableRow',],
        'tableRow'       => ['tableCell', 'tableHeader',],
        'tableCell'      => self::BLOCKS,
        'tableHeader'    => self::BLOCKS,
        'horizontalRule' => [],
        'pageBreak'      => [],
        'hardBreak'      => [],
        'text'           => [],
    ];

    // Éléments qui demandent au moins un paragraphe : l'éditeur ne sait pas les ouvrir vides
    private const array NEVER_EMPTY = ['doc', 'listItem', 'blockquote', 'tableCell', 'tableHeader',];

    // Éléments retirés quand ils sont vides
    private const array DROPPED_WHEN_EMPTY = ['bulletList', 'orderedList', 'table', 'tableRow',];

    private const array ALIGNMENTS = ['left', 'center', 'right', 'justify',];

    private const int MAX_DEPTH = 40;

    /**
     * @param  array<mixed>  $content
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public static function clean(array $content): array
    {
        if (($content['type'] ?? null) !== 'doc') {
            throw new InvalidArgumentException('Document sans racine.');
        }

        return self::node($content, 0) ?? throw new InvalidArgumentException('Document vide.');
    }

    // Le document a-t-il quelque chose à lire ? Un tableau aux cellules vides ou une ligne seule ne comptent pas
    public static function isBlank(?array $content): bool
    {
        if ($content === null) {
            return true;
        }

        if (trim((string) ($content['text'] ?? ''), " \t\n\r\u{A0}") !== '') {
            return false;
        }

        foreach ($content['content'] ?? [] as $child) {
            if (!self::isBlank($child)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private static function node(array $node, int $depth): ?array
    {
        $type = $node['type'] ?? null;

        if (!is_string($type) || !array_key_exists($type, self::CHILDREN) || $depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Élément inconnu ou trop profond.');
        }

        if ($type === 'text') {
            return self::text($node);
        }

        $clean = ['type' => $type,];
        $attributes = self::attributes($type, is_array($node['attrs'] ?? null) ? $node['attrs'] : []);

        if ($attributes !== []) {
            $clean['attrs'] = $attributes;
        }

        $children = self::children($type, $node['content'] ?? [], $depth);

        if ($children === [] && in_array($type, self::DROPPED_WHEN_EMPTY, true)) {
            return null;
        }

        if ($children === [] && in_array($type, self::NEVER_EMPTY, true)) {
            $children = [['type' => 'paragraph',],];
        }

        if ($children !== []) {
            $clean['content'] = $children;
        }

        return $clean;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function children(string $type, mixed $children, int $depth): array
    {
        if (!is_array($children)) {
            throw new InvalidArgumentException('Contenu illisible.');
        }

        $clean = [];

        foreach ($children as $child) {
            if (!is_array($child) || !in_array($child['type'] ?? null, self::CHILDREN[$type], true)) {
                throw new InvalidArgumentException('Élément mal placé.');
            }

            $clean[] = self::node($child, $depth + 1);
        }

        return array_values(array_filter($clean));
    }

    /**
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private static function text(array $node): ?array
    {
        if (!is_string($node['text'] ?? null)) {
            // Un texte vide arrive en null (ConvertEmptyStringsToNull) ; toute autre valeur est refusée
            return ($node['text'] ?? null) === null ? null : throw new InvalidArgumentException('Texte illisible.');
        }

        // Caractères de contrôle retirés : PostgreSQL refuse le caractère nul dans une colonne JSON
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $node['text']);

        if ($text === '') {
            return null;
        }

        $marks = self::marks(is_array($node['marks'] ?? null) ? $node['marks'] : []);

        return ['type' => 'text', ...($marks === [] ? [] : ['marks' => $marks,]), 'text' => $text,];
    }

    /**
     * @param  array<mixed>  $marks
     * @return list<array<string, mixed>>
     */
    private static function marks(array $marks): array
    {
        $clean = [];

        foreach ($marks as $mark) {
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;
            $attributes = is_array($mark['attrs'] ?? null) ? $mark['attrs'] : [];

            $kept = match ($type) {
                'bold', 'italic', 'underline', 'strike' => ['type' => $type,],
                'textStyle' => self::withAttributes($type, [
                    'color'    => self::color($attributes['color'] ?? null),
                    'fontSize' => self::fontSize($attributes['fontSize'] ?? null),
                ]),
                'highlight' => self::withAttributes($type, ['color' => self::color($attributes['color'] ?? null),]),
                'link'      => self::withAttributes($type, ['href' => self::href($attributes['href'] ?? null),]),
                default     => null,
            };

            if ($kept !== null) {
                // Un style ne compte qu'une fois par texte
                $clean[$type] = $kept;
            }
        }

        return array_values($clean);
    }

    /**
     * @param  array<string, string|null>  $attributes
     * @return array<string, mixed>|null
     */
    private static function withAttributes(string $type, array $attributes): ?array
    {
        $attributes = array_filter($attributes, fn (?string $value) => $value !== null);

        return $attributes === [] ? null : ['type' => $type, 'attrs' => $attributes,];
    }

    /**
     * @param  array<mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function attributes(string $type, array $attributes): array
    {
        $align = $attributes['textAlign'] ?? null;
        $aligned = in_array($align, self::ALIGNMENTS, true) && $align !== 'left' ? ['textAlign' => $align,] : [];

        return match ($type) {
            'paragraph'   => $aligned,
            'heading'     => ['level' => self::integer($attributes['level'] ?? null, 1, 3) ?? 1, ...$aligned,],
            'orderedList' => ['start' => self::integer($attributes['start'] ?? null, 0, 9999) ?? 1,],
            'tableCell', 'tableHeader' => self::cellAttributes($attributes),
            default       => [],
        };
    }

    /**
     * Étendue et largeurs d'une cellule : une largeur par colonne couverte, en pixels, ou aucune.
     *
     * @param  array<mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function cellAttributes(array $attributes): array
    {
        $colspan = self::integer($attributes['colspan'] ?? null, 1, 50) ?? 1;
        $widths = is_array($attributes['colwidth'] ?? null)
            ? array_map(fn (mixed $width) => self::integer($width, 1, 2000), array_values($attributes['colwidth']))
            : [];

        return [
            'colspan'  => $colspan,
            'rowspan'  => self::integer($attributes['rowspan'] ?? null, 1, 200) ?? 1,
            'colwidth' => count($widths) === $colspan && !in_array(null, $widths, true) ? $widths : null,
        ];
    }

    private static function integer(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) && $value >= $min && $value <= $max ? $value : null;
    }

    // « #rrggbb » en minuscules ; « #rgb » et « rgb(1, 2, 3) » (couleurs collées depuis un autre logiciel) y sont ramenées
    private static function color(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        if (preg_match('/^#[0-9a-f]{6}$/D', $value) === 1) {
            return $value;
        }

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $value, $parts) === 1) {
            return '#'.$parts[1].$parts[1].$parts[2].$parts[2].$parts[3].$parts[3];
        }

        if (preg_match('/^rgb\((\d{1,3}), ?(\d{1,3}), ?(\d{1,3})\)$/D', $value, $parts) === 1) {
            return sprintf('#%02x%02x%02x', min(255, (int) $parts[1]), min(255, (int) $parts[2]), min(255, (int) $parts[3]));
        }

        return null;
    }

    // Taille en points, de 8 à 72 ; une taille en pixels (collage) est convertie
    private static function fontSize(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{1,3}(?:\.\d{1,4})?)(pt|px)$/D', trim($value), $parts) !== 1) {
            return null;
        }

        $points = round($parts[2] === 'px' ? (float) $parts[1] * 0.75 : (float) $parts[1], 1);

        return $points >= 8 && $points <= 72 ? $points.'pt' : null;
    }

    // Adresse d'un lien : web, mail ou téléphone seulement (jamais `javascript:` ni `data:`)
    private static function href(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 2000 && preg_match('/^(https?:\/\/|mailto:|tel:)[^\s\x00-\x1F]+$/iD', $value) === 1
            ? $value
            : null;
    }
}
