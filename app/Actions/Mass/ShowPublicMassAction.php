<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassProgramPartDTO;
use App\DTOs\Mass\PublicMassDTO;
use App\Enums\MassStatus;
use App\Exceptions\MassNotPublishedException;
use App\Repositories\MassRepository;
use App\Support\MassProgramBuilder;

// Programme public d'une messe (KAN-11, US-22) : sans connexion, par l'UUID de son adresse depuis KAN-105 (le jeton du lien
// de partage avant). 404 pour un UUID inconnu ; un brouillon (KAN-110) donne aussi un 404, avec le code « pas encore
// publié » (MassNotPublishedException) et rien de la messe. Les parties sont celles que le PPTX projette
// (MassProgramBuilder) : une partie sans cantique, ou sans section cochée, n'apparaît pas (maquette 06-Programme-public : pas
// de Communion vide). La messe n'est lue qu'une fois, avec sa composition (revue de la PR de KAN-11)
readonly class ShowPublicMassAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $uuid): PublicMassDTO
    {
        $mass = $this->masses->findByUuidForPublic($uuid);

        // Statut rangé : « prêt » couvre aussi un programme terminé (prêt, date passée), toujours lisible
        if ($mass->status !== MassStatus::Ready) {
            throw new MassNotPublishedException();
        }

        $program = MassProgramBuilder::build($mass);

        return new PublicMassDTO(
            $program->mass,
            array_values(array_filter($program->parts, fn (MassProgramPartDTO $part) => $part->slidesCount > 0)),
        );
    }
}
