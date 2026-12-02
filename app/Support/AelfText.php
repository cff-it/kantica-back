<?php

namespace App\Support;

// Texte reçu de l'AELF (KAN-109), en HTML (`<p>`, `<br />`, `<strong>`, `<em>`) : rendu en texte simple avant d'être
// enregistré. Comme dans une page, un retour à la ligne du code HTML n'est qu'un espace ; un retour à la ligne par `<br />`,
// une ligne vide entre deux paragraphes ; espaces autour des lignes retirés, espaces insécables intérieurs gardés
// (« Seigneur Dieu ? »). Null pour un texte vide
final class AelfText
{
    public static function clean(mixed $html): ?string
    {
        if (!is_string($html)) {
            return null;
        }

        $text = preg_replace('/\r?\n/u', ' ', $html);
        $text = preg_replace('/<br\s*\/?>/iu', "\n", $text);
        $text = preg_replace('/<\/p\s*>/iu', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(
            fn (string $line) => preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $line),
            explode("\n", $text),
        );
        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

        return $text === '' ? null : $text;
    }

    // Une ligne seule (référence, titre) : espaces réduits, null si vide
    public static function line(mixed $value): ?string
    {
        $text = self::clean($value);

        return $text === null ? null : preg_replace('/\s+/u', ' ', $text);
    }
}
