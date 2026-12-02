<?php

namespace App\Actions\Song;

use App\Repositories\LibrettoRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'un livret par l'admin (KAN-96, décision du cadrage) : les pages des chants dans ce livret partent avec lui,
// les chants restent au répertoire. L'écran annonce d'abord le nombre de chants concernés. Le livret est verrouillé avant
// d'être supprimé : un enregistrement de chant qui y pose une page au même moment passe avant ou après, jamais entre les
// deux (sinon une clé étrangère vers un livret disparu, erreur 500)
readonly class DeleteLibrettoAction
{
    public function __construct(private LibrettoRepository $libretti) {}

    public function __invoke(int $id): void
    {
        DB::transaction(fn () => $this->libretti->delete($this->libretti->findByIdForUpdate($id)));
    }
}
