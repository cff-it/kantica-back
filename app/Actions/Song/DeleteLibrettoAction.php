<?php

namespace App\Actions\Song;

use App\Repositories\LibrettoRepository;
use App\Repositories\SongRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un livret par l'admin (KAN-96, décision du cadrage) : les pages des chants dans ce livret partent avec lui,
// les chants restent au répertoire. L'écran annonce d'abord le nombre de chants concernés. Le livret est verrouillé avant
// d'être supprimé : un enregistrement de chant qui y pose une page au même moment passe avant ou après, jamais entre les
// deux (sinon une clé étrangère vers un livret disparu, erreur 500)
readonly class DeleteLibrettoAction
{
    public function __construct(
        private LibrettoRepository $libretti,
        private SongRepository $songs,
    ) {}

    public function __invoke(int $id): void
    {
        $songIds = DB::transaction(function () use ($id): array {
            $libretto = $this->libretti->findByIdForUpdate($id);
            $songIds = $this->songs->idsInLibretto($libretto->id);
            $this->libretti->delete($libretto);

            return $songIds;
        });

        // Texte de recherche de ses anciens chants (KAN-101), recalculé sans lui une fois la suppression validée, hors de la
        // transaction (même raison que pour le renommage)
        $this->songs->refreshSearchAfterCommit($songIds);
    }
}
