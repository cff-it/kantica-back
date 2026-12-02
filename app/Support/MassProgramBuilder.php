<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSong;

/**
 * Assemblage du programme d'une messe déjà chargée avec sa composition (`parts.massSong.song.sections`,
 * `parts.massSong.sections`) : les éléments qui acceptent un chant, dans leur ordre (US-17, KAN-107), nommés par leur libellé
 * (« Chant d'entrée »), puis, pour chaque chant, ses strophes cochées
 * dans l'ordre de chant (US-18), un refrain répété autant de fois qu'il revient. Partagé par le programme des membres et le
 * PPTX (BuildMassProgramAction, KAN-5 et KAN-19) et par le programme public (ShowPublicMassAction, KAN-11), qui charge la
 * messe par son jeton : une seule lecture (revue de la PR de KAN-11).
 *
 * Une partie sans cantique, ou dont aucune section n'est cochée, ne donne aucune diapositive (« partie ignorée »). Le
 * surtitre d'une diapositive est « Élément · Strophe » (« Chant d'entrée · Refrain », « Chant d'entrée · Couplet 2 ») ; pour un chant
 * d'une seule section (« Texte complet » : Kyrie, Sanctus), le nom de la partie seul.
 */
final class MassProgramBuilder
{
    public static function build(Mass $mass): MassProgramDTO
    {
        $parts = [];
        $slides = [];

        // Les éléments qui n'acceptent pas de chant (lectures, annonces…, KAN-107) n'ont pas encore de diapositive : le
        // programme et le PPTX les ajouteront avec leur texte (KAN-112)
        foreach ($mass->parts->filter(fn (MassPart $part) => $part->allows_song)->values() as $index => $part) {
            $massSong = $part->massSong;
            $partSlides = $massSong === null ? [] : self::slides($part, $massSong);

            $parts[] = new MassProgramPartDTO(
                id: $part->id,
                number: $index + 1,
                name: $part->label,
                songId: $massSong?->song->id,
                songTitle: $massSong?->song->title,
                summary: $massSong === null
                    ? null
                    : SectionOrderSummary::of($massSong->song->sections, $massSong->sections),
                slidesCount: count($partSlides),
            );
            array_push($slides, ...$partSlides);
        }

        return new MassProgramDTO($mass, $parts, $slides);
    }

    /**
     * @return list<MassProgramSlideDTO>
     */
    private static function slides(MassPart $part, MassSong $massSong): array
    {
        $sections = $massSong->song->sections->values();
        $labels = array_combine($sections->pluck('id')->all(), SectionLabels::of($sections));
        $byId = $sections->keyBy('id');
        $partName = $part->label;
        $slides = [];

        foreach ($massSong->sections as $item) {
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            // « Chant d'entrée · Couplet 2 », « Chant d'entrée · Refrain », « Chant d'entrée · Pont » (libellé de la strophe, KAN-97) ; le nom de la
            // partie seul pour un chant d'une seule strophe
            $label = $sections->count() === 1 ? $partName : $partName.' · '.$labels[$section->id];
            $layout = SlideLyrics::paginate($section->lyrics);

            foreach ($layout['pages'] as $lines) {
                $slides[] = new MassProgramSlideDTO(
                    partId: $part->id,
                    label: $label,
                    lines: $lines,
                    fontSize: $layout['size'],
                );
            }
        }

        return $slides;
    }
}
