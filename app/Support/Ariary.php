<?php

namespace App\Support;

// Montant en ariary pour un message (KAN-120) : « 12 500 Ar », chiffres groupés par trois (espace fine insécable), espace
// insécable avant l'unité ; même écriture que `formatAriary` du front (`src/lib/ariary.ts`)
final class Ariary
{
    public static function format(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{202F}")."\u{00A0}Ar";
    }
}
