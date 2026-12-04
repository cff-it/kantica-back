<?php

namespace App\Actions\User;

use App\DTOs\User\CommissionDTO;
use App\Models\Commission;
use App\Repositories\CommissionRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'une commission par l'admin (KAN-114) : sans membre ni droit, qui se règlent ensuite
readonly class CreateCommissionAction
{
    public function __construct(private CommissionRepository $commissions) {}

    public function __invoke(CommissionDTO $dto): Commission
    {
        try {
            return $this->commissions->create($dto->name);
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré par une autre requête entre le contrôle de la requête et l'écriture (index
            // unique du nom). Une autre contrainte unique est relancée telle quelle
            if (!$this->commissions->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette commission existe déjà.',],]);
        }
    }
}
