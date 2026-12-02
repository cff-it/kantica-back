<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\SongCategory;
use App\Models\User;

// Catégories de chants (KAN-95). Les routes appellent la Policy avec la classe (403 avant tout 404) ; la modification et
// la suppression l'appellent aussi avec la catégorie (FormRequests), d'où `?SongCategory $category = null`
class SongCategoryPolicy
{
    // Formulaire d'un chant, filtres et pastilles du répertoire : les trois rôles, comme le répertoire
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    // Ajout, modification et suppression réservés à l'admin, comme pour les chants
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function update(User $user, ?SongCategory $category = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function delete(User $user, ?SongCategory $category = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
