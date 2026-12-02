<?php

namespace App\Actions\Song;

use App\DTOs\Song\SongCategoryDTO;
use App\Models\SongCategory;
use App\Repositories\SongCategoryRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'une catégorie de l'ordinaire de la liturgie ou d'un thème par l'admin (KAN-95)
readonly class CreateSongCategoryAction
{
    public function __construct(private SongCategoryRepository $categories) {}

    public function __invoke(SongCategoryDTO $dto): SongCategory
    {
        try {
            return $this->categories->create([
                'name'   => $dto->name,
                'color'  => $dto->color,
                'family' => $dto->family,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré dans la même famille par une autre requête entre le contrôle de la requête et
            // l'écriture (index unique (famille, nom)). Une autre contrainte unique (uuid) est relancée telle quelle
            if (!$this->categories->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette catégorie existe déjà dans cette famille.',],]);
        }
    }
}
