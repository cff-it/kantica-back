<?php

namespace App\Actions\Song;

use App\DTOs\Song\SongCategoryDTO;
use App\Enums\SongCategoryFamily;
use App\Models\SongCategory;
use App\Repositories\SongCategoryRepository;
use App\Repositories\SongRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Modification d'une catégorie par l'admin (KAN-95) : nom, couleur, et famille (reclasser un thème dans l'ordinaire, et
// inversement). Les chants qui la portent la gardent. Un temps liturgique ne se modifie pas : la liste est fixe, et son
// code sert aux suggestions de chants des messes. La catégorie est verrouillée avant d'être lue, comme pour la
// suppression : une suppression simultanée passe avant (404) ou après, jamais entre la lecture et l'écriture (revue de
// la PR)
readonly class UpdateSongCategoryAction
{
    public function __construct(
        private SongCategoryRepository $categories,
        private SongRepository $songs,
    ) {}

    public function __invoke(SongCategoryDTO $dto): SongCategory
    {
        try {
            $category = DB::transaction(function () use ($dto): SongCategory {
                $category = $this->categories->findByIdForUpdate((int) $dto->id);

                if ($category->family === SongCategoryFamily::Season) {
                    throw ValidationException::withMessages(['category' => ['Un temps liturgique ne se modifie pas.',],]);
                }

                return $this->categories->update($category, [
                    'name'   => $dto->name,
                    'color'  => $dto->color,
                    'family' => $dto->family,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateSongCategoryAction)
            if (!$this->categories->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette catégorie existe déjà dans cette famille.',],]);
        }

        // Son nom est dans le texte de recherche de ses chants (KAN-101) : recalculé une fois le changement validé, hors de la
        // transaction, pour ne pas tenir ce verrou en écrivant les chants (un chant enregistré en même temps les verrouille dans
        // l'ordre inverse)
        $this->songs->refreshSearchAfterCommit($this->songs->idsWithCategory($category->id));

        return $category;
    }
}
