<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\PublicLyricsDTO;
use App\Enums\MassStatus;
use App\Exceptions\MassNotPublishedException;
use App\Models\MassPart;
use App\Repositories\MassRepository;
use App\Support\SectionLabels;
use App\Support\VerseNumbering;
use Illuminate\Database\Eloquent\ModelNotFoundException;

// Paroles d'un cantique d'une messe publique (KAN-11, lien « Paroles » du programme public) : les sections cochées, dans
// l'ordre de chant défini pour cette messe (un refrain répété revient autant de fois), chacune avec son type et le numéro
// de sa pastille (fiche du cantique). Messe désignée par l'UUID de son adresse depuis KAN-105. 404 pour un UUID inconnu, un
// brouillon (avec le code « pas encore publié »), une partie d'une autre messe, ou une partie que le programme public ne
// montre pas (sans cantique, ou sans section cochée)
readonly class ShowPublicMassLyricsAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $uuid, int $partId): PublicLyricsDTO
    {
        $mass = $this->masses->findByUuidForPublic($uuid);

        if ($mass->status !== MassStatus::Ready) {
            throw new MassNotPublishedException();
        }

        /** @var MassPart|null $part */
        $part = $mass->parts->firstWhere('id', $partId);
        $massSong = $part?->massSong;

        if ($massSong === null) {
            throw (new ModelNotFoundException())->setModel(MassPart::class, [$partId,]);
        }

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
                // Libellé affiché au-dessus de la strophe (KAN-97) : « Couplet 2 », « Refrain », « Pont »
                'label'  => $labels[$section->id],
                'text'   => (string) $section->lyrics,
            ];
        }

        if ($lyrics === []) {
            throw (new ModelNotFoundException())->setModel(MassPart::class, [$partId,]);
        }

        return new PublicLyricsDTO($part->id, $part->type->name, $massSong->song->title, $massSong->song->author, $lyrics);
    }
}
