<?php

namespace App\Actions\User;

use App\DTOs\User\SetCommissionRightsDTO;
use App\Enums\PermissionName;
use App\Models\Commission;
use App\Repositories\CommissionRepository;
use App\Repositories\PermissionRepository;
use App\Services\UserRightsService;
use Illuminate\Support\Facades\DB;

// Droits d'une commission (KAN-114), cochés par l'admin dans le tableau des droits : la liste complète remplace l'ancienne.
// La commission est verrouillée d'abord : deux changements passent l'un après l'autre. Renvoie la commission complète
readonly class SetCommissionRightsAction
{
    public function __construct(
        private CommissionRepository $commissions,
        private PermissionRepository $permissions,
        private UserRightsService $rights,
    ) {}

    public function __invoke(SetCommissionRightsDTO $dto): Commission
    {
        $commission = DB::transaction(function () use ($dto): Commission {
            $commission = $this->commissions->findByIdForUpdate($dto->commissionId);

            $this->permissions->syncCommission(
                $commission,
                array_map(fn (PermissionName $right) => $right->value, $dto->rights),
            );

            return $commission;
        });

        $this->rights->forget();

        return $this->commissions->withDetails($commission);
    }
}
