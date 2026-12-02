<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Libretto;
use App\Models\User;

// Livrets (KAN-96). Les routes appellent la Policy avec la classe (403 avant tout 404) ; la modification et la suppression
// l'appellent aussi avec le livret (FormRequests), d'où `?Libretto $libretto = null`
class LibrettoPolicy
{
    // Formulaire d'un chant, choix d'un livret au-dessus du répertoire : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    // Ajout, modification et suppression réservés à l'admin, comme pour les chants et les catégories
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function update(User $user, ?Libretto $libretto = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function delete(User $user, ?Libretto $libretto = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
