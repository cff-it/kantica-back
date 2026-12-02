<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\MassSongSection;
use App\Models\SongSection;
use Illuminate\Support\Collection;

// Résumé de l'ordre de chant d'un chant de messe (KAN-7 et KAN-17) : « R · C1 · R · C2 », sur la carte de chaque partie
// de la composition, puis repris par la prévisualisation (US-20) et le PPTX (US-19). Seules les strophes cochées comptent.
// Un chant d'une seule strophe (Kyrie ou Sanctus grégorien, par exemple) se résume « Texte complet », comme sur la
// maquette. Numéros de VerseNumbering : « C2 » pour un couplet, « R » pour un refrain unique, « R1 », « R2 » quand le chant
// en a plusieurs ; une strophe « autre » s'écrit avec son libellé entier, « Pont » ou « Pont 2 » (décision du cadrage de
// KAN-97, plus lisible qu'une abréviation)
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
        $displayLabels = array_combine($sections->pluck('id')->all(), SectionLabels::of($sections));
        $byId = $sections->keyBy('id');
        $labels = [];

        foreach ($order as $item) {
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            $labels[] = match ($section->type) {
                SectionType::Chorus => 'R'.($numbers[$section->id] ?? ''),
                SectionType::Verse  => 'C'.$numbers[$section->id],
                default             => $displayLabels[$section->id],
            };
        }

        if ($sections->count() === 1 && count($labels) === 1) {
            return self::FULL_TEXT;
        }

        return implode(' · ', $labels);
    }
}
