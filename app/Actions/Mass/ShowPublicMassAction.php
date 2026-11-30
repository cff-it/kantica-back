<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\PublicMassDTO;
use App\Repositories\MassRepository;

// Programme public d'une messe (KAN-11, US-22) : sans connexion, par le jeton de son lien de partage, seulement si la messe
// est publique (404 sinon, sans dire si elle existe). Les parties sont celles que le PPTX projette (BuildMassProgramAction) :
// une partie sans cantique, ou sans section cochée, n'apparaît pas (maquette 06-Programme-public : pas de Communion vide)
readonly class ShowPublicMassAction
{
    public function __construct(
        private MassRepository $masses,
        private BuildMassProgramAction $buildProgram,
    ) {}

    public function __invoke(string $token): PublicMassDTO
    {
        $program = ($this->buildProgram)($this->masses->findPublicByToken($token)->id);

        return new PublicMassDTO(
            $program->mass,
            array_values(array_filter($program->parts, fn (MassProgramPartDTO $part) => $part->slidesCount > 0)),
        );
    }
}
