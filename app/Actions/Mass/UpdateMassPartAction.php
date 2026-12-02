<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\UpdateMassPartDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Élément d'une messe modifié (KAN-107) : son libellé, son texte, « Projeter » (KAN-112). Un texte n'est accepté que par un
// élément qui en porte (`allows_text` : prière, annonce, lecture…, ou un chant récité comme le Credo) ; un texte vide le
// retire. Seule une annonce, une prière ou une antienne se projette au choix. L'élément est verrouillé, comme pour sa
// composition. Renvoie la messe composée
readonly class UpdateMassPartAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(UpdateMassPartDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $part = $this->masses->findPartOfMassForUpdate($dto->massId, $dto->partId);

            if ($dto->hasText && $dto->text !== null && !$part->allows_text) {
                throw ValidationException::withMessages(['text' => 'Cet élément ne porte pas de texte.',]);
            }

            if ($dto->hasProjected && $dto->projected && !$part->kind->isProjectable()) {
                throw ValidationException::withMessages([
                    'projected' => 'Seules une annonce, une prière ou une antienne se projettent au choix.',
                ]);
            }

            $attributes = [];

            if ($dto->hasLabel) {
                $attributes['label'] = $dto->label;
            }

            if ($dto->hasText) {
                $attributes['text'] = $dto->text;
            }

            if ($dto->hasProjected) {
                $attributes['projected'] = $dto->projected;
            }

            $this->masses->updatePart($part, $attributes);
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
