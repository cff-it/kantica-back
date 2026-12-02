<?php

namespace App\Actions\Song;

use App\Models\MassSetting;
use App\Repositories\MassSettingRepository;
use Illuminate\Database\Eloquent\Collection;

// Messes chantées (KAN-99), par nom, chacune avec ses chants : écran « Messes chantées », formulaire d'un chant et filtre
// du répertoire
readonly class ListMassSettingsAction
{
    public function __construct(private MassSettingRepository $massSettings) {}

    /**
     * @return Collection<int, MassSetting>
     */
    public function __invoke(): Collection
    {
        return $this->massSettings->all();
    }
}
