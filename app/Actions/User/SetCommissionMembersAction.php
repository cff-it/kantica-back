<?php

namespace App\Actions\User;

use App\DTOs\User\SetCommissionMembersDTO;
use App\Models\Commission;
use App\Repositories\CommissionRepository;
use App\Repositories\MemberRepository;
use App\Services\UserRightsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membres d'une commission (KAN-114) : le front envoie la liste complète, synchronisée dans une transaction (membres manquants
 * ajoutés, membres retirés enlevés) ; l'appel est idempotent. Un compte peut être dans plusieurs commissions. La commission est
 * verrouillée d'abord : deux saisies passent l'une après l'autre. Seuls les membres de la liste de saisie des présences
 * (actifs et en attente, sans le compte administrateur originel) peuvent entrer, comme pour les animateurs d'une messe
 * (KAN-26). Renvoie la commission avec ses membres et ses droits
 */
readonly class SetCommissionMembersAction
{
    public function __construct(
        private CommissionRepository $commissions,
        private MemberRepository $members,
        private UserRightsService $rights,
    ) {}

    public function __invoke(SetCommissionMembersDTO $dto): Commission
    {
        $commission = DB::transaction(function () use ($dto): Commission {
            $commission = $this->commissions->findByIdForUpdate($dto->commissionId);

            $unknownIds = array_values(array_diff($dto->memberIds, $this->members->attendeeIds()));

            if ($unknownIds !== []) {
                throw ValidationException::withMessages([
                    'member_ids' => ['Membre inconnu : '.implode(', ', $unknownIds).'.',],
                ]);
            }

            $this->commissions->syncMembers($commission, $dto->memberIds);

            return $commission;
        });

        // Les droits des membres entrés ou sortis ont changé
        $this->rights->forget();

        return $this->commissions->withDetails($commission);
    }
}
