<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassDTO;
use App\Models\Mass;
use App\Models\User;
use App\Repositories\MassRepository;
use Illuminate\Support\Facades\DB;

// Nouvelle messe (KAN-21, US-16) : créée avec la copie de la structure des messes (KAN-107), éléments vides dans leur ordre,
// prêts pour la composition (KAN-7), et son programme en brouillon (KAN-110, valeur par défaut de la base). Son créateur est gardé : lui et
// l'admin peuvent la supprimer (MassPolicy::delete)
readonly class CreateMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(MassDTO $dto, User $creator): Mass
    {
        return DB::transaction(function () use ($dto, $creator) {
            $mass = $this->masses->create([
                'date'            => $dto->date,
                'liturgical_name' => $dto->liturgicalName,
                'prayer_cycle'    => $dto->cycle,
                'created_by'      => $creator->id,
            ]);

            $this->masses->createParts($mass);

            // Relue pour la réponse : valeurs par défaut de la base (`status`) et parties dans l'ordre
            return $this->masses->findWithParts($mass->id);
        });
    }
}
