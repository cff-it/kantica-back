<?php

namespace App\Actions\Song;

use App\DTOs\Song\CreateLiturgicalThemeDTO;
use App\Models\SongTheme;
use App\Repositories\SongThemeRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'un thème liturgique par l'admin (KAN-23)
readonly class CreateLiturgicalThemeAction
{
    public function __construct(private SongThemeRepository $themes) {}

    public function __invoke(CreateLiturgicalThemeDTO $dto): SongTheme
    {
        try {
            return $this->themes->create(['name' => $dto->name, 'color' => $dto->color,]);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré par une autre requête entre le contrôle de la requête et l'écriture (index
            // unique de `song_themes.name`). Une autre contrainte unique (uuid) est relancée telle quelle
            if (!$this->themes->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce thème existe déjà.',],]);
        }
    }
}
