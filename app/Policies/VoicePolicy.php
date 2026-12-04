<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\UserRightsService;

/**
 * Types de voix de chaque pupitre (KAN-116), enregistrée pour le modèle Voice. Aucune règle par type : les abilities sont
 * appelées avec la classe (403 avant tout 404).
 */
class VoicePolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Listes des types : à qui gère les membres, qui choisit le type sur la fiche (l'admin a tous les droits)
    public function viewAny(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageMembers);
    }

    // Compléter et corriger les listes : l'admin seul (décision du cadrage du lot 7 : « rôles, commissions et listes de types
    // de voix réservés à l'admin »), même face à un compte qui a tous les droits
    public function manage(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
