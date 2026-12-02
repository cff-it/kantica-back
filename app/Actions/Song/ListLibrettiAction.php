<?php

namespace App\Actions\Song;

use App\Models\Libretto;
use App\Repositories\LibrettoRepository;
use Illuminate\Database\Eloquent\Collection;

// Livrets de la chorale (KAN-96), dans l'ordre de leur création, avec le nombre de chants de chacun : écran « Livrets »,
// formulaire d'un chant et choix d'un livret au-dessus du répertoire
readonly class ListLibrettiAction
{
    public function __construct(private LibrettoRepository $libretti) {}

    /**
     * @return Collection<int, Libretto>
     */
    public function __invoke(): Collection
    {
        return $this->libretti->all();
    }
}
