<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\MassSongSection;
use App\Models\SongSection;
use Illuminate\Support\Collection;

// Résumé de l'ordre de chant d'un cantique de messe (KAN-7 et KAN-17) : « R · C1 · R · C2 », sur la carte de chaque partie
// de la composition, puis repris par la prévisualisation (US-20) et le PPTX (US-19). Seules les sections cochées comptent.
// Un cantique d'une seule section (Kyrie ou Sanctus grégorien, par exemple) se résume « Texte complet », comme sur la
// maquette. Le numéro d'un couplet est celui de sa pastille sur la fiche (VerseNumbering)
final class SectionOrderSummary
{
    public const string FULL_TEXT = 'Texte complet';

    /**
     * @param  Collection<int, SongSection>  $sections  sections du cantique, dans l'ordre du répertoire
     * @param  iterable<MassSongSection>  $order  ordre de chant de la messe
     */
    public static function of(Collection $sections, iterable $order): string
    {
        $sections = $sections->values();
        $numbers = array_combine($sections->pluck('id')->all(), VerseNumbering::displayNumbers($sections));
        $byId = $sections->keyBy('id');
        $labels = [];

        foreach ($order as $item) {
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            $labels[] = match ($section->type) {
                SectionType::Chorus => 'R',
                SectionType::Verse  => 'C'.$numbers[$section->id],
                default             => 'P',
            };
        }

        if ($sections->count() === 1 && count($labels) === 1) {
            return self::FULL_TEXT;
        }

        return implode(' · ', $labels);
    }
}
