<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\SetMassAnimatorsDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use App\Repositories\MemberRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Animateurs d'une messe (KAN-26) : le rôle de messe « Animation » du MCD (`mass_role_assignments`), décision du cadrage
 * du 1er décembre 2026. Le front envoie la liste complète, synchronisée dans une transaction (animateurs manquants
 * ajoutés, animateurs retirés supprimés) : l'appel est idempotent, et l'index unique (messe, rôle, membre) garantit
 * qu'un membre n'anime qu'une fois une même messe. La messe est verrouillée d'abord : deux saisies passent l'une après
 * l'autre. Seuls les membres de la liste de saisie des présences (actifs et en attente, sans le compte administrateur
 * originel) peuvent animer. Les autres rôles de messe ne sont pas touchés. Renvoie la messe composée
 */
readonly class SetMassAnimatorsAction
{
    public function __construct(
        private MassRepository $masses,
        private MemberRepository $members,
    ) {}

    public function __invoke(SetMassAnimatorsDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $mass = $this->masses->findByIdForUpdate($dto->massId);

            $unknownIds = array_values(array_diff($dto->memberIds, $this->members->attendeeIds()));

            if ($unknownIds !== []) {
                throw ValidationException::withMessages([
                    'member_ids' => ['Membre inconnu : '.implode(', ', $unknownIds).'.',],
                ]);
            }

            $role = $this->masses->animationRole();
            $current = $this->masses->animatorIds($mass, $role);

            $this->masses->removeAnimators($mass, $role, array_values(array_diff($current, $dto->memberIds)));
            $this->masses->addAnimators($mass, $role, array_values(array_diff($dto->memberIds, $current)));
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
