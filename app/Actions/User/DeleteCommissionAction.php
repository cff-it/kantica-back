<?php

namespace App\Actions\User;

use App\Repositories\CommissionRepository;
use App\Services\UserRightsService;
use Illuminate\Support\Facades\DB;

// Suppression d'une commission par l'admin (KAN-114) : ses membres la quittent et perdent ses droits (ceux de leur rôle et
// de leurs autres commissions restent). Verrouillée avant d'être supprimée : un changement simultané passe avant ou après
readonly class DeleteCommissionAction
{
    public function __construct(
        private CommissionRepository $commissions,
        private UserRightsService $rights,
    ) {}

    public function __invoke(int $id): void
    {
        DB::transaction(fn () => $this->commissions->delete($this->commissions->findByIdForUpdate($id)));

        $this->rights->forget();
    }
}
