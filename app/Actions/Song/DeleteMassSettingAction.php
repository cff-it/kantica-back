<?php

namespace App\Actions\Song;

use App\Repositories\MassSettingRepository;
use App\Repositories\SongRepository;
use Illuminate\Support\Facades\DB;

// Suppression d'une messe chantée par l'admin (KAN-99, décision du cadrage) : ses chants restent au répertoire, sans messe
// chantée. L'écran annonce d'abord leur nombre. La messe chantée est verrouillée avant d'être supprimée : un enregistrement de
// chant qui la pose au même moment passe avant ou après, jamais entre les deux
readonly class DeleteMassSettingAction
{
    public function __construct(
        private MassSettingRepository $massSettings,
        private SongRepository $songs,
    ) {}

    public function __invoke(int $id): void
    {
        $songIds = DB::transaction(function () use ($id): array {
            $massSetting = $this->massSettings->findByIdForUpdate($id);
            $songIds = $this->songs->idsWithMassSetting($massSetting->id);
            $this->massSettings->delete($massSetting);

            return $songIds;
        });

        // Texte de recherche de ses anciens chants (KAN-101), recalculé sans elle une fois la suppression validée, hors de la
        // transaction (même raison que pour le renommage)
        $this->songs->refreshSearchAfterCommit($songIds);
    }
}
