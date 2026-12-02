<?php

namespace App\Actions\Mass;

use App\Models\MassPartType;
use App\Repositories\MassStructureRepository;
use Illuminate\Database\Eloquent\Collection;

// Structure des messes de la chorale (KAN-107) : ses éléments dans leur ordre, avec la catégorie de l'ordinaire des chants
readonly class ListMassStructureAction
{
    public function __construct(private MassStructureRepository $structure) {}

    /**
     * @return Collection<int, MassPartType>
     */
    public function __invoke(): Collection
    {
        return $this->structure->all();
    }
}
