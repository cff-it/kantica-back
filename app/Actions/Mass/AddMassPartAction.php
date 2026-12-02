<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\AddMassPartDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Élément ajouté à une messe (KAN-107) : en dernier, copie de ce qu'on lui donne (repris de la structure ou nouveau). La messe
// est verrouillée : deux ajouts, un retrait ou un déplacement simultanés passent l'un après l'autre, sans prendre la même
// place. 100 éléments au plus. Renvoie la messe composée
readonly class AddMassPartAction
{
    private const int MAX_PARTS = 100;

    public function __construct(private MassRepository $masses) {}

    public function __invoke(AddMassPartDTO $dto): Mass
    {
        DB::transaction(function () use ($dto) {
            $mass = $this->masses->findByIdForUpdate($dto->massId);

            if ($this->masses->countParts($mass->id) >= self::MAX_PARTS) {
                throw ValidationException::withMessages([
                    'label' => 'Une messe ne peut pas dépasser '.self::MAX_PARTS.' éléments.',
                ]);
            }

            $this->masses->addPart($mass, [
                'label'            => $dto->label,
                'kind'             => $dto->kind,
                'song_category_id' => $dto->categoryId,
                'allows_song'      => $dto->allowsSong,
                'allows_text'      => $dto->allowsText,
                'reading'          => $dto->reading,
            ]);
        });

        return $this->masses->findWithComposition($dto->massId);
    }
}
