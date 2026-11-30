<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use App\Enums\SectionType;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSong;
use App\Models\SongSection;

/**
 * Assemblage du programme d'une messe déjà chargée avec sa composition (`parts.type`, `parts.massSong.song.sections`,
 * `parts.massSong.sections`) : les parties dans l'ordre liturgique (US-17), puis, pour chaque cantique, ses sections cochées
 * dans l'ordre de chant (US-18), un refrain répété autant de fois qu'il revient. Partagé par le programme des membres et le
 * PPTX (BuildMassProgramAction, KAN-5 et KAN-19) et par le programme public (ShowPublicMassAction, KAN-11), qui charge la
 * messe par son jeton : une seule lecture (revue de la PR de KAN-11).
 *
 * Une partie sans cantique, ou dont aucune section n'est cochée, ne donne aucune diapositive (« partie ignorée »). Le
 * surtitre d'une diapositive est « Partie · Section » (« Entrée · Refrain », « Entrée · Couplet 2 ») ; pour un cantique
 * d'une seule section (« Texte complet » : Kyrie, Sanctus), le nom de la partie seul.
 */
final class MassProgramBuilder
{
    public static function build(Mass $mass): MassProgramDTO
    {
        $parts = [];
        $slides = [];

        foreach ($mass->parts->values() as $index => $part) {
            $massSong = $part->massSong;
            $partSlides = $massSong === null ? [] : self::slides($part, $massSong);

            $parts[] = new MassProgramPartDTO(
                id: $part->id,
                number: $index + 1,
                name: $part->type->name,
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
        $numbers = array_combine($sections->pluck('id')->all(), VerseNumbering::displayNumbers($sections));
        $byId = $sections->keyBy('id');
        $partName = $part->type->name;
        $slides = [];

        foreach ($massSong->sections as $item) {
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            $label = $sections->count() === 1
                ? $partName
                : self::label($partName, $section, $numbers[$section->id]);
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

    // « Entrée · Refrain », « Entrée · Couplet 2 » (numéro de la pastille de la fiche), « Entrée · Pont »
    private static function label(string $partName, SongSection $section, ?int $number): string
    {
        $sectionName = match ($section->type) {
            SectionType::Chorus => 'Refrain',
            SectionType::Verse  => 'Couplet '.$number,
            SectionType::Bridge => 'Pont',
            default             => null,
        };

        return $sectionName === null ? $partName : $partName.' · '.$sectionName;
    }
}
