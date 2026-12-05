<?php

namespace App\Actions\Event;

use App\DTOs\Event\PlaceDTO;
use App\Models\Place;
use App\Repositories\PlaceRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ajout ou modification d'un lieu (KAN-117). Le lieu modifié est verrouillé : une suppression simultanée passe avant (404)
// ou après. Deux ajouts simultanés du même nom passent la validation : l'index unique refuse le second, rendu en 422 comme
// un doublon
readonly class SavePlaceAction
{
    public function __construct(private PlaceRepository $places) {}

    public function __invoke(PlaceDTO $dto): Place
    {
        try {
            return DB::transaction(fn () => $dto->id === null
                ? $this->places->create($dto->attributes())
                : $this->places->update($this->places->findForUpdate($dto->id), $dto->attributes()));
        } catch (UniqueConstraintViolationException $exception) {
            if (!$this->places->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce lieu existe déjà.',],]);
        }
    }
}
