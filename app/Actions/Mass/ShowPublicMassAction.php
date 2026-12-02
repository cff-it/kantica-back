<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\PublicMassDTO;
use App\DTOs\Mass\PublicMassPartDTO;
use App\Enums\MassElementKind;
use App\Models\MassPart;
use App\Repositories\MassRepository;
use App\Support\MassProgramBuilder;
use App\Support\MassSongLyrics;

// Programme public d'une messe (KAN-11, US-22 ; déroulé complet depuis KAN-111, en une réponse) : sans connexion, par l'UUID
// de son adresse depuis KAN-105 (le jeton du lien de partage avant). Chaque élément chanté porte ses paroles dans l'ordre de
// chant ; une annonce ou une prière, son texte. 404 pour un UUID inconnu ; un brouillon (KAN-110) donne aussi un 404, avec le code « pas encore
// publié » et rien de la messe (`findPublishedByUuid`). Les éléments chantés sont ceux que le PPTX projette
// (MassProgramBuilder) : un élément sans chant, ou sans strophe cochée, n'apparaît pas (maquette 06-Programme-public : pas
// de Communion vide). Les lectures du jour (KAN-109) y sont, à leur place, avec leur référence et leur titre seulement : leur
// texte reste aux membres (décision du cadrage du lot 6). La messe n'est lue qu'une fois, avec sa composition (revue de la PR
// de KAN-11)
readonly class ShowPublicMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $uuid): PublicMassDTO
    {
        $mass = $this->masses->findPublishedByUuid($uuid);
        // Un élément chanté projeté (KAN-112 : les diapositives d'une annonce ou du refrain du psaume ne sont pas un chant)
        $sung = collect(MassProgramBuilder::build($mass)->parts)
            ->filter(fn (MassProgramPartDTO $part) => $part->sung)
            ->keyBy('id');
        $parts = [];

        foreach ($mass->parts as $part) {
            /** @var MassPart $part */
            $song = $sung->get($part->id);
            $hasReading = $part->reference !== null || $part->title !== null;
            // Le texte d'une annonce ou d'une prière (préparé par la chorale) ; celui d'une lecture reste aux membres
            $text = in_array($part->kind, [MassElementKind::Announcement, MassElementKind::Prayer,], true)
                && $part->text !== null && trim($part->text) !== ''
                ? $part->text
                : null;

            // Un élément sans rien à montrer n'apparaît pas (KAN-111)
            if ($song === null && !$hasReading && $text === null) {
                continue;
            }

            $parts[] = new PublicMassPartDTO(
                id: $part->id,
                name: $part->label,
                songTitle: $song?->songTitle,
                reference: $hasReading ? $part->reference : null,
                readingTitle: $hasReading ? $part->title : null,
                kind: $part->kind,
                songAuthor: $song === null ? null : $part->massSong?->song->author,
                sections: $song === null || $part->massSong === null ? [] : MassSongLyrics::of($part->massSong),
                text: $text,
            );
        }

        return new PublicMassDTO($mass, $parts);
    }
}
