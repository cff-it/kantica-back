<?php

namespace App\Support;

use App\Models\MassSong;

// Paroles d'un chant dans une messe (KAN-11 ; KAN-111) : ses strophes cochées, dans l'ordre de chant de la messe (un refrain
// répété revient autant de fois), chacune avec son type, le numéro de sa pastille (fiche du chant) et son libellé affiché
// (« Couplet 2 », « Refrain », « Pont », KAN-97). Le chant doit être chargé avec ses strophes et son ordre de chant
final class MassSongLyrics
{
    /**
     * @return list<array{type: string|null, number: int|null, label: string, text: string}>
     */
    public static function of(MassSong $massSong): array
    {
        $sections = $massSong->song->sections->values();
        $numbers = array_combine($sections->pluck('id')->all(), VerseNumbering::displayNumbers($sections));
        $labels = array_combine($sections->pluck('id')->all(), SectionLabels::of($sections));
        $byId = $sections->keyBy('id');
        $lyrics = [];

        foreach ($massSong->sections as $item) {
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            $lyrics[] = [
                'type'   => $section->type?->value,
                'number' => $numbers[$section->id],
                'label'  => $labels[$section->id],
                'text'   => (string) $section->lyrics,
            ];
        }

        return $lyrics;
    }
}
