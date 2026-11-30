<?php

namespace App\Support;

use Illuminate\Support\Str;

// Initiales d'un avatar (« VR ») : première lettre du prénom puis du nom, en capitales, accents gardés (« É »). Même règle
// que `getInitials` du front (`lib/names.ts`), pour que l'avatar d'un classement ressemble à ceux des autres écrans
final class Initials
{
    public static function of(?string $firstName, ?string $lastName): string
    {
        return Str::upper(self::firstLetter($firstName).self::firstLetter($lastName));
    }

    private static function firstLetter(?string $value): string
    {
        return mb_substr(trim((string) $value), 0, 1);
    }
}
