<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\SetMassPartOrderDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Ordre des éléments d'une messe (KAN-107, glisser-déposer) : la liste doit contenir chaque élément de la messe, une fois. La
// messe est verrouillée avant de relire ses éléments : un ajout ou un retrait simultané passe avant ou après, et une liste
// devenue fausse entre-temps donne un 422 plutôt qu'un ordre incomplet. Renvoie la messe composée
readonly class SetMassPartOrderAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(SetMassPartOrderDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $mass = $this->masses->findByIdForUpdate($dto->massId);
            $current = $this->masses->partIds($mass->id);
            $sent = $dto->partIds;
            sort($current);
            sort($sent);

            if ($current !== $sent) {
                throw ValidationException::withMessages([
                    'part_ids' => 'Les éléments de la messe ont changé entre-temps : rechargez la page.',
                ]);
            }

            $this->masses->setPartPositions($mass->id, $dto->partIds);
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
