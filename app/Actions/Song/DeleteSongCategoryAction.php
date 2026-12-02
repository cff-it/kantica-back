<?php

namespace App\Actions\Song;

use App\Enums\SongCategoryFamily;
use App\Repositories\SongCategoryRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Suppression d'une catégorie de l'ordinaire ou d'un thème par l'admin (KAN-95, décision du cadrage : l'écran annonce
// d'abord le nombre de chants qui la portent). Les chants la perdent, sans autre changement. Un temps liturgique ne se
// supprime pas. La catégorie est verrouillée avant d'être lue : un enregistrement de chant qui la pose au même moment
// passe avant ou après, jamais entre les deux (sinon une clé étrangère vers une catégorie disparue, erreur 500)
readonly class DeleteSongCategoryAction
{
    public function __construct(private SongCategoryRepository $categories) {}

    public function __invoke(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $category = $this->categories->findByIdForUpdate($id);

            if ($category->family === SongCategoryFamily::Season) {
                throw ValidationException::withMessages(['category' => ['Un temps liturgique ne se supprime pas.',],]);
            }

            $this->categories->delete($category);
        });
    }
}
