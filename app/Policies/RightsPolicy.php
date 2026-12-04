<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

// Écran « Commissions et droits » (KAN-114, porte `manage-rights`) : commissions (nom, membres, droits) et droits du Bureau
// et du Membre, réservés à l'admin (décision du cadrage), comme les rôles. Sans modèle propre, comme les classements
class RightsPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
