<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\PublicMassDTO;
use App\Repositories\MassRepository;
use App\Support\MassProgramBuilder;

// Programme public d'une messe (KAN-11, US-22) : sans connexion, par le jeton de son lien de partage, seulement si la messe
// est publique (404 sinon, sans dire si elle existe). Les parties sont celles que le PPTX projette (MassProgramBuilder) :
// une partie sans cantique, ou sans section cochée, n'apparaît pas (maquette 06-Programme-public : pas de Communion vide).
// La messe n'est lue qu'une fois, avec sa composition, par son jeton (revue de la PR) : pas de seconde lecture qui coûterait
// le double et pourrait renvoyer une messe dépubliée entre-temps
readonly class ShowPublicMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $token): PublicMassDTO
    {
        $program = MassProgramBuilder::build($this->masses->findPublicByToken($token));

        return new PublicMassDTO(
            $program->mass,
            array_values(array_filter($program->parts, fn (MassProgramPartDTO $part) => $part->slidesCount > 0)),
        );
    }
}
