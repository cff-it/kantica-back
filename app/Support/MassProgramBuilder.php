<?php

namespace App\Support;

use App\DTOs\Mass\MassProgramDTO;
use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\MassProgramSlideDTO;
use App\Enums\MassElementKind;
use App\Enums\MassReading;
use App\Enums\ProgramSkipReason;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassSong;

/**
 * Assemblage du programme d'une messe déjà chargée avec sa composition (`parts.massSong.song.sections`,
 * `parts.massSong.sections`) : **tous ses éléments, dans leur ordre** (KAN-112), nommés par leur libellé (« Chant
 * d'entrée »), chacun avec ses diapositives ou la raison de leur absence. Partagé par le programme des membres et le PPTX
 * (BuildMassProgramAction, KAN-5 et KAN-19) et par le programme public (ShowPublicMassAction, KAN-11), qui charge la messe
 * par son UUID : une seule lecture.
 *
 * Diapositives d'un élément (décisions du cadrage du lot 6) :
 * - un **chant** (ou tout élément qui en a un) : ses strophes cochées dans l'ordre de chant (US-18), un refrain répété autant
 *   de fois qu'il revient ; surtitre « Élément · Strophe » (« Chant d'entrée · Refrain »), le libellé seul pour un chant d'une
 *   seule strophe. Sans chant : « aucun chant » ; sans strophe cochée : « aucune strophe » ;
 * - le **psaume** (lecture du jour `psaume`, KAN-109) : son chant s'il en a un, sinon son refrain (titre de la lecture), sur
 *   une diapositive « Psaume · Refrain » ; ni l'un ni l'autre : « ni chant ni refrain » ;
 * - une **lecture** : jamais projetée ;
 * - une **annonce, une prière ou une antienne** : son texte quand elle est cochée « Projeter » (surtitre : son libellé),
 *   après son chant s'il en a un (refrain de la prière universelle) ; non cochée : « non projetée » ; cochée sans texte :
 *   « aucun texte » ;
 * - un **autre élément** : son chant s'il en a un ; sinon il ne se projette pas.
 *
 * Paroles et textes suivent le même découpage (SlideLyrics). Le gabarit du PPTX ne change pas (MassSlideDeck).
 */
final class MassProgramBuilder
{
    public static function build(Mass $mass): MassProgramDTO
    {
        $parts = [];
        $slides = [];

        foreach ($mass->parts->values() as $index => $part) {
            $massSong = $part->massSong;
            $songSlides = $massSong === null ? [] : self::songSlides($part, $massSong);
            // Le refrain du psaume, quand il n'a pas de chant projeté ; puis le texte d'un élément coché « Projeter », après son
            // chant s'il en a un : calculé à un seul endroit, avec ou sans strophe cochée (revue de la PR)
            $refrainSlides = $songSlides === [] && $part->reading === MassReading::Psalm
                ? self::textSlides($part, 'refrain', $part->label.' · Refrain', $part->title)
                : [];
            $textSlides = self::projectsText($part) ? self::textSlides($part, 'text', $part->label, $part->text) : [];
            $partSlides = [...$songSlides, ...$refrainSlides, ...$textSlides,];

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
                kind: $part->kind,
                projected: $part->projected,
                sung: $songSlides !== [],
                skipReason: $partSlides === [] ? self::skipReason($part, $massSong) : null,
            );
            array_push($slides, ...$partSlides);
        }

        return new MassProgramDTO($mass, $parts, $slides);
    }

    // Une annonce, une prière ou une antienne cochée « Projeter » : son texte a sa diapositive
    private static function projectsText(MassPart $part): bool
    {
        return $part->kind->isProjectable() && $part->projected;
    }

    // Pourquoi un élément n'a aucune diapositive. « Projeter » coché sans texte l'emporte sur un chant sans strophe cochée :
    // c'est le texte de l'élément que la personne a demandé de projeter (revue de la PR)
    private static function skipReason(MassPart $part, ?MassSong $massSong): ProgramSkipReason
    {
        if (self::projectsText($part)) {
            return ProgramSkipReason::NoText;
        }

        if ($massSong !== null) {
            return ProgramSkipReason::NoSection;
        }

        if ($part->reading === MassReading::Psalm) {
            return ProgramSkipReason::NoRefrain;
        }

        return match (true) {
            $part->kind->isProjectable()                => ProgramSkipReason::NotProjected,
            $part->kind === MassElementKind::Reading    => ProgramSkipReason::Reading,
            $part->kind === MassElementKind::Song       => ProgramSkipReason::NoSong,
            $part->allows_song                          => ProgramSkipReason::NoSong,
            default                                     => ProgramSkipReason::NotProjectable,
        };
    }

    /**
     * Un texte (refrain du psaume, annonce, prière) découpé comme des paroles, sous un surtitre ; aucun texte : aucune
     * diapositive. `$source` (« refrain » ou « text ») et le rang de la page font la source de chaque diapositive (KAN-124)
     *
     * @return list<MassProgramSlideDTO>
     */
    private static function textSlides(MassPart $part, string $source, string $label, ?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $layout = SlideLyrics::paginate($text);

        return array_map(fn (array $lines, int $page) => new MassProgramSlideDTO(
            partId: $part->id,
            label: $label,
            lines: $lines,
            fontSize: $layout['size'],
            sourceKey: $source.':'.($page + 1),
        ), $layout['pages'], array_keys($layout['pages']));
    }

    /**
     * @return list<MassProgramSlideDTO>
     */
    private static function songSlides(MassPart $part, MassSong $massSong): array
    {
        $sections = $massSong->song->sections->values();
        $labels = array_combine($sections->pluck('id')->all(), SectionLabels::of($sections));
        $byId = $sections->keyBy('id');
        $partName = $part->label;
        $slides = [];
        // Rang de chaque strophe dans l'ordre de chant, cochée ou non (KAN-124) : décocher le 1er refrain ne fait pas passer
        // les retouches du 2e sur un autre
        $occurrences = [];

        foreach ($massSong->sections as $item) {
            $occurrence = $occurrences[$item->song_section_id] = ($occurrences[$item->song_section_id] ?? 0) + 1;
            $section = $byId->get($item->song_section_id);

            if (!$item->selected || $section === null) {
                continue;
            }

            // « Chant d'entrée · Couplet 2 », « Chant d'entrée · Refrain », « Chant d'entrée · Pont » (libellé de la strophe,
            // KAN-97) ; le nom de l'élément seul pour un chant d'une seule strophe
            $label = $sections->count() === 1 ? $partName : $partName.' · '.$labels[$section->id];
            $layout = SlideLyrics::paginate($section->lyrics);

            foreach ($layout['pages'] as $page => $lines) {
                $slides[] = new MassProgramSlideDTO(
                    partId: $part->id,
                    label: $label,
                    lines: $lines,
                    fontSize: $layout['size'],
                    sourceKey: 'song:'.$section->id.':'.$occurrence.':'.($page + 1),
                );
            }
        }

        return $slides;
    }
}
