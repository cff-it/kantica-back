<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;

// Ancien lien de partage d'un programme (KAN-11, `/public/masses/{jeton}`), déjà envoyé à des fidèles : il mène à la nouvelle
// adresse de la messe, son UUID (KAN-105). Quel que soit le statut : la nouvelle adresse applique elle-même la règle du
// brouillon (« pas encore publié »). 404 pour un jeton inconnu. Le jeton ne sert plus qu'à cela : aucun n'est plus créé
readonly class ResolveLegacyMassLinkAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $token): Mass
    {
        return $this->masses->findByShareToken($token);
    }
}
