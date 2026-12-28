<?php

namespace App\Support;

/**
 * HTML d'un document rédigé, pour son export en PDF. Il part du contenu enregistré, déjà limité par DocumentContent aux
 * éléments et aux attributs connus ; tout texte et toute adresse sont échappés.
 */
final class DocumentHtml
{
    /**
     * @param  array<string, mixed>  $content
     */
    public static function render(array $content): string
    {
        return self::children($content);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function node(array $node): string
    {
        $attributes = $node['attrs'] ?? [];

        return match ($node['type']) {
            'text'           => self::text($node),
            'hardBreak'      => '<br>',
            'horizontalRule' => '<hr>',
            'pageBreak'      => '<div class="page-break"></div>',
            // Une ligne vide garde sa hauteur
            'paragraph'      => '<p'.self::align($attributes).'>'.(self::children($node) ?: '&nbsp;').'</p>',
            'heading'        => self::heading($node),
            'bulletList'     => '<ul>'.self::children($node).'</ul>',
            'orderedList'    => '<ol start="'.(int) ($attributes['start'] ?? 1).'">'.self::children($node).'</ol>',
            'listItem'       => '<li>'.self::children($node).'</li>',
            'blockquote'     => '<blockquote>'.self::children($node).'</blockquote>',
            'table'          => '<table class="grid">'.self::children($node).'</table>',
            'tableRow'       => '<tr>'.self::children($node).'</tr>',
            'tableCell'      => self::cell('td', $node),
            'tableHeader'    => self::cell('th', $node),
            default          => '',
        };
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function children(array $node): string
    {
        return implode('', array_map(self::node(...), $node['content'] ?? []));
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function heading(array $node): string
    {
        // Le titre du document est le h1 de la page : ceux du texte commencent au h2
        $tag = 'h'.((int) ($node['attrs']['level'] ?? 1) + 1);

        return "<{$tag}".self::align($node['attrs'] ?? []).'>'.self::children($node)."</{$tag}>";
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function cell(string $tag, array $node): string
    {
        $attributes = $node['attrs'] ?? [];
        $widths = $attributes['colwidth'] ?? null;

        return "<{$tag}"
            .' colspan="'.(int) ($attributes['colspan'] ?? 1).'"'
            .' rowspan="'.(int) ($attributes['rowspan'] ?? 1).'"'
            // Pixels de l'éditeur (96 par pouce) en points
            .(is_array($widths) ? ' style="width: '.round(array_sum($widths) * 0.75).'pt"' : '')
            .'>'.self::children($node)."</{$tag}>";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function align(array $attributes): string
    {
        return isset($attributes['textAlign']) ? ' style="text-align: '.e($attributes['textAlign']).'"' : '';
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function text(array $node): string
    {
        $html = e($node['text']);

        foreach ($node['marks'] ?? [] as $mark) {
            $attributes = $mark['attrs'] ?? [];
            $html = match ($mark['type']) {
                'bold'      => "<strong>{$html}</strong>",
                'italic'    => "<em>{$html}</em>",
                'underline' => "<u>{$html}</u>",
                'strike'    => "<s>{$html}</s>",
                'highlight' => '<span style="background-color: '.e($attributes['color']).'">'.$html.'</span>',
                'textStyle' => '<span style="'.self::textStyle($attributes).'">'.$html.'</span>',
                'link'      => '<a href="'.e($attributes['href']).'">'.$html.'</a>',
                default     => $html,
            };
        }

        return $html;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private static function textStyle(array $attributes): string
    {
        return (isset($attributes['color']) ? 'color: '.e($attributes['color']).'; ' : '')
            .(isset($attributes['fontSize']) ? 'font-size: '.e($attributes['fontSize']).';' : '');
    }
}
