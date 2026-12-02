<?php

namespace App\Actions\Song;

use App\Repositories\MassSettingRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'une messe chantée par l'admin (KAN-99, décision du cadrage) : ses chants restent au répertoire, sans messe
// chantée. L'écran annonce d'abord leur nombre. La messe chantée est verrouillée avant d'être supprimée : un enregistrement de
// chant qui la pose au même moment passe avant ou après, jamais entre les deux
readonly class DeleteMassSettingAction
{
    public function __construct(private MassSettingRepository $massSettings) {}

    public function __invoke(int $id): void
    {
        DB::transaction(fn () => $this->massSettings->delete($this->massSettings->findByIdForUpdate($id)));
    }
}
