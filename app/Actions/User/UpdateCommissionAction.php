<?php

namespace App\Actions\User;

use App\DTOs\User\CommissionDTO;
use App\Models\Commission;
use App\Repositories\CommissionRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Renommage d'une commission par l'admin (KAN-114) : membres et droits restent. La commission est verrouillée avant d'être
// lue : une suppression simultanée passe avant (404) ou après
readonly class UpdateCommissionAction
{
    public function __construct(private CommissionRepository $commissions) {}

    public function __invoke(CommissionDTO $dto): Commission
    {
        try {
            return DB::transaction(fn (): Commission => $this->commissions->rename(
                $this->commissions->findByIdForUpdate((int) $dto->id),
                $dto->name,
            ));
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateCommissionAction)
            if (!$this->commissions->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette commission existe déjà.',],]);
        }
    }
}
