<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;
use App\Services\UserRightsService;

/**
 * Fiches de recensement des autres membres (US-08), enregistrée pour le modèle UserProfile.
 *
 * Aucune règle par fiche : seul le droit « gérer les membres » compte (KAN-114 ; avant, le bureau et l'admin), les abilities
 * sont donc appelées avec la classe (`->can('view', UserProfile::class)`). Seule exception, la liste des membres sans leurs
 * coordonnées, ouverte aussi au droit « régler les messes » (animateurs). Un membre consulte et modifie sa propre fiche via
 * `/api/me/profile`.
 */
class MemberProfilePolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Liste des membres : qui gère les membres, et qui règle les messes, pour choisir les animateurs d'une messe (KAN-26) ;
    // celui-ci n'y voit pas les coordonnées (viewContacts)
    public function viewAny(User $user): bool
    {
        return $this->manages($user) || $this->rights->has($user, PermissionName::ConfigureMasses);
    }

    // Téléphone et adresse de contact dans la liste des membres
    public function viewContacts(User $user): bool
    {
        return $this->manages($user);
    }

    public function view(User $user): bool
    {
        return $this->manages($user);
    }

    public function create(User $user): bool
    {
        return $this->manages($user);
    }

    public function update(User $user): bool
    {
        return $this->manages($user);
    }

    private function manages(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }
}
