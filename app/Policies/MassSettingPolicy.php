<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\MassSetting;
use App\Models\User;

// Messes chantées (KAN-99). Les routes appellent la Policy avec la classe (403 avant tout 404) ; la modification et la
// suppression l'appellent aussi avec la messe chantée (FormRequests), d'où `?MassSetting $massSetting = null`
class MassSettingPolicy
{
    // Formulaire d'un chant, filtre du répertoire, fiche : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    public function view(User $user, ?MassSetting $massSetting = null): bool
    {
        return $this->viewAny($user);
    }

    // Ajout, modification et suppression réservés à l'admin, comme pour les chants
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function update(User $user, ?MassSetting $massSetting = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function delete(User $user, ?MassSetting $massSetting = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
