<?php

namespace App\Actions\Song;

use App\DTOs\Song\MassSettingDTO;
use App\Models\MassSetting;
use App\Repositories\MassSettingRepository;
use App\Repositories\SongRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Modification d'une messe chantée par l'admin (KAN-99) : nom et compositeur ; ses chants restent. Elle est verrouillée
// avant d'être lue, comme pour la suppression : une suppression simultanée passe avant (404) ou après
readonly class UpdateMassSettingAction
{
    public function __construct(
        private MassSettingRepository $massSettings,
        private SongRepository $songs,
    ) {}

    public function __invoke(MassSettingDTO $dto): MassSetting
    {
        try {
            $massSetting = DB::transaction(fn (): MassSetting => $this->massSettings->update(
                $this->massSettings->findByIdForUpdate((int) $dto->id),
                ['name' => $dto->name, 'composer' => $dto->composer,],
            ));
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateMassSettingAction)
            if (!$this->massSettings->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Cette messe chantée existe déjà.',],]);
        }

        // Son nom et son compositeur sont dans le texte de recherche de ses chants (KAN-101) : recalculé une fois le changement validé, hors de la
        // transaction, pour ne pas tenir ce verrou en écrivant les chants (un chant enregistré en même temps les verrouille dans
        // l'ordre inverse)
        $this->songs->refreshSearchAfterCommit($this->songs->idsWithMassSetting($massSetting->id));

        return $massSetting;
    }
}
