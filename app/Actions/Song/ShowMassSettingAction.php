<?php

namespace App\Actions\Song;

use App\Models\MassSetting;
use App\Repositories\MassSettingRepository;

// Une messe chantée avec ses chants (KAN-99)
readonly class ShowMassSettingAction
{
    public function __construct(private MassSettingRepository $massSettings) {}

    public function __invoke(int $id): MassSetting
    {
        return $this->massSettings->findWithSongs($id);
    }
}
