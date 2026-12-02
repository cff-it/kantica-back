<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\PublicLyricsDTO;
use App\Models\MassPart;
use App\Repositories\MassRepository;
use App\Support\MassSongLyrics;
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
        /** @var MassPart|null $part */
        $part = $this->masses->findPublishedByUuid($uuid)->parts->firstWhere('id', $partId);
        $massSong = $part?->massSong;

        if ($massSong === null) {
            throw (new ModelNotFoundException())->setModel(MassPart::class, [$partId,]);
        }

        // Mêmes paroles que le déroulé du programme public (KAN-111)
        $lyrics = MassSongLyrics::of($massSong);

        if ($lyrics === []) {
            throw (new ModelNotFoundException())->setModel(MassPart::class, [$partId,]);
        }

        return new PublicLyricsDTO($part->id, $part->label, $massSong->song->title, $massSong->song->author, $lyrics);
    }
}
