<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\SongSection;

// Libellé affiché d'une strophe (KAN-97) : « Couplet 2 », « Refrain » ou « Refrain 2 » (seulement quand le chant a
// plusieurs refrains, ou un numéro saisi), « Pont » ou « Pont 2 » pour une strophe « autre » (son libellé, suivi de son
// numéro saisi). Les numéros sont ceux de VerseNumbering. Repris par la fiche, le formulaire, le programme, le PPTX et le
// résumé de l'ordre de chant
final class SectionLabels
{
    /**
     * @param  iterable<SongSection>  $sections  les strophes dans l'ordre du chant (position)
     * @return list<string> un libellé par strophe, dans le même ordre
     */
    public static function of(iterable $sections): array
    {
        $sections = is_array($sections) ? array_values($sections) : iterator_to_array($sections, false);
        $numbers = VerseNumbering::displayNumbers($sections);

        return array_map(
            fn (SongSection $section, ?int $number) => self::label($section, $number),
            $sections,
            $numbers,
        );
    }

    private static function label(SongSection $section, ?int $number): string
    {
        $name = match ($section->type) {
            SectionType::Verse  => 'Couplet',
            SectionType::Chorus => 'Refrain',
            SectionType::Other  => trim((string) $section->label) ?: 'Autre',
            default             => 'Strophe',
        };

        return $number === null ? $name : $name.' '.$number;
    }
}
