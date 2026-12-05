<?php

namespace App\Support;

// Montant en ariary pour un message (KAN-120) : « 12 500 Ar », chiffres groupés par trois (espace fine insécable, comme
// `Intl.NumberFormat('fr-FR')` du front), espace insécable avant l'unité
final class Ariary
{
    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{202F}")."\u{00A0}Ar";
    }
}
