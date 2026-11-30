<?php

namespace App\Actions\Song;

use App\DTOs\Song\UpdateLiturgicalThemeDTO;
use App\Models\SongTheme;
use App\Repositories\SongThemeRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Modification du nom ou de la couleur d'un thème liturgique par l'admin (KAN-23) : les cantiques qui l'utilisent le
// gardent, sous son nouveau nom
readonly class UpdateLiturgicalThemeAction
{
    public function __construct(private SongThemeRepository $themes) {}

    public function __invoke(UpdateLiturgicalThemeDTO $dto): SongTheme
    {
        try {
            return $this->themes->update($this->themes->findById($dto->id), ['name' => $dto->name, 'color' => $dto->color,]);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateLiturgicalThemeAction)
            if (!$this->themes->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce thème existe déjà.',],]);
        }
    }
}
