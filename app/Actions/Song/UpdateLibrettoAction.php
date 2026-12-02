<?php

namespace App\Actions\Song;

use App\DTOs\Song\LibrettoDTO;
use App\Models\Libretto;
use App\Repositories\LibrettoRepository;
use App\Repositories\SongRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Modification d'un livret par l'admin (KAN-96) : nom et couleur ; les pages des chants restent. Le livret est verrouillé
// avant d'être lu, comme pour la suppression : une suppression simultanée passe avant (404) ou après
readonly class UpdateLibrettoAction
{
    public function __construct(
        private LibrettoRepository $libretti,
        private SongRepository $songs,
    ) {}

    public function __invoke(LibrettoDTO $dto): Libretto
    {
        try {
            $libretto = DB::transaction(fn (): Libretto => $this->libretti->update(
                $this->libretti->findByIdForUpdate((int) $dto->id),
                ['name' => $dto->name, 'color' => $dto->color,],
            ));
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateLibrettoAction)
            if (!$this->libretti->isNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce livret existe déjà.',],]);
        }

        // Son nom est dans le texte de recherche de ses chants (KAN-101) : recalculé une fois le changement validé, hors de la
        // transaction, pour ne pas tenir ce verrou en écrivant les chants (un chant enregistré en même temps les verrouille dans
        // l'ordre inverse)
        $this->songs->refreshSearchAfterCommit($this->songs->idsInLibretto($libretto->id));

        return $libretto;
    }
}
