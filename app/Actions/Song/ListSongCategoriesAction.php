<?php

namespace App\Actions\Song;

use App\Repositories\SongCategoryRepository;
use Illuminate\Database\Eloquent\Collection;

// Catégories de chants (KAN-95) : écran « Catégories », choix des catégories d'un chant et filtres du répertoire. Dans
// l'ordre de l'écran (temps liturgiques, ordinaire de la liturgie, thèmes), avec le nombre de chants de chacune
readonly class ListSongCategoriesAction
{
    public function __construct(private SongCategoryRepository $categories) {}

    public function __invoke(): Collection
    {
        return $this->categories->all();
    }
}
