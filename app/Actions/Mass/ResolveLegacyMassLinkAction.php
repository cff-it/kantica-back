<?php

namespace App\Actions\Mass;

use App\Models\Mass;
use App\Repositories\MassRepository;

// Ancien lien de partage d'un programme (KAN-11, `/public/masses/{jeton}`), déjà envoyé à des fidèles : il mène à la nouvelle
// adresse de la messe, son UUID (KAN-105). Seulement pour un programme prêt ou terminé : un brouillon donne un 404, comme
// avant (KAN-110), sans livrer son UUID (revue de la PR) ; un jeton inconnu aussi. Le jeton ne sert plus qu'à cela : aucun
// n'est plus créé
readonly class ResolveLegacyMassLinkAction
{
    public function __construct(private MassRepository $masses) {}

    public function __invoke(string $token): Mass
    {
        return $this->masses->findPublishedByShareToken($token);
    }
}
