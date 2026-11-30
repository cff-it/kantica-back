<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

// Classements (KAN-3) : aucun modèle ne les porte, la règle est déclarée comme porte (`view-rankings`, AppServiceProvider)
class RankingPolicy
{
    // Tout membre validé : les trois rôles, de Membre à Admin, comme le répertoire. Le compte doit aussi être validé
    // (middleware `account.active` de la route) ; un compte sans rôle reçoit un 403
    public function view(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }
}
