<?php

namespace App\Actions\Song;

use App\DTOs\Song\LibrettoDTO;
use App\Models\Libretto;
use App\Repositories\LibrettoRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'un livret par l'admin (KAN-96)
readonly class CreateLibrettoAction
{
    public function __construct(private LibrettoRepository $libretti) {}

    public function __invoke(LibrettoDTO $dto): Libretto
    {
        try {
            return $this->libretti->create(['name' => $dto->name, 'color' => $dto->color,]);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré par une autre requête entre le contrôle de la requête et l'écriture (index
            // unique du nom). Une autre contrainte unique (uuid) est relancée telle quelle
            if (!$this->libretti->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce livret existe déjà.',],]);
        }
    }
}
