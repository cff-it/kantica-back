<?php

namespace App\Support;

use App\Models\External;
use Illuminate\Support\Str;

/**
 * Ordre d'affichage des externes (liste des externes, fiche d'un membre) : nom puis prénom, sans tenir compte de la casse ni des
 * accents, comme les membres (MemberSortKey). L'identifiant départage les homonymes.
 */
final class ExternalSortKey
{
    /**
     * @return array{0: string, 1: string, 2: int}
     */
    public static function of(External $external): array
    {
        return [
            self::normalize($external->last_name),
            self::normalize((string) $external->first_name),
            $external->id,
        ];
    }

    private static function normalize(string $value): string
    {
        return Str::ascii(Str::lower($value));
    }
}
