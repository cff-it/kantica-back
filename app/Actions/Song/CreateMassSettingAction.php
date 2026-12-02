<?php

namespace App\Actions\Song;

use App\DTOs\Song\MassSettingDTO;
use App\Models\MassSetting;
use App\Repositories\MassSettingRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'une messe chantée par l'admin (KAN-99)
readonly class CreateMassSettingAction
{
    public function __construct(private MassSettingRepository $massSettings) {}

    public function __invoke(MassSettingDTO $dto): MassSetting
    {
        try {
            return $this->massSettings->create(['name' => $dto->name, 'composer' => $dto->composer,]);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré par une autre requête entre le contrôle de la requête et l'écriture (index
            // unique du nom). Une autre contrainte unique (uuid) est relancée telle quelle
            if (!$this->massSettings->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette messe chantée existe déjà.',],]);
        }
    }
}
