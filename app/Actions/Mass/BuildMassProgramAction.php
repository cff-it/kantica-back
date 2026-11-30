<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use App\Enums\SectionType;
use App\Models\MassPart;
use App\Models\MassSong;
use App\Models\SongSection;
use App\Repositories\MassRepository;
use App\Support\SectionOrderSummary;
use App\Support\SlideLyrics;
use App\Support\VerseNumbering;

/**
 * Programme d'une messe (KAN-5, US-20 ; KAN-19, US-19) : les parties dans l'ordre liturgique (US-17), puis, pour chaque
 * cantique, ses sections cochées dans l'ordre de chant (US-18), un refrain répété autant de fois qu'il revient. La
 * prévisualisation (`GET /api/masses/{mass}/program`) et le PPTX (`GET /api/masses/{mass}/pptx`) partent de ce même
 * programme : l'aperçu correspond toujours au fichier.
 *
 * Une partie sans cantique, ou dont aucune section n'est cochée, ne donne aucune diapositive (« partie ignorée »). Le
 * surtitre d'une diapositive est « Partie · Section » (« Entrée · Refrain », « Entrée · Couplet 2 ») ; pour un cantique
 * d'une seule section (« Texte complet » : Kyrie, Sanctus), le nom de la partie seul. Lecture seule.
 */
readonly class BuildMassProgramAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(int $massId): MassProgramDTO
    {
        $mass = $this->masses->findForProgram($massId);
        $parts = [];
        $slides = [];

        foreach ($mass->parts->values() as $index => $part) {
            $massSong = $part->massSong;
            $partSlides = $massSong === null ? [] : $this->slides($part, $massSong);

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
    private function slides(MassPart $part, MassSong $massSong): array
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
                : $this->label($partName, $section, $numbers[$section->id]);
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
    private function label(string $partName, SongSection $section, ?int $number): string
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
