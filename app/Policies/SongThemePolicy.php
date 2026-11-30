<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\SongTheme;
use App\Models\User;

// Thèmes liturgiques (KAN-23). Les routes appellent la Policy avec la classe (403 avant tout 404) ; la modification
// l'appelle aussi avec le thème (UpdateLiturgicalThemeRequest), d'où `?SongTheme $theme = null`
class SongThemePolicy
{
    // Liste déroulante du formulaire et filtres du répertoire : les trois rôles, comme le répertoire (SongPolicy::viewAny)
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    // Ajout et modification réservés à l'admin, comme ceux des cantiques
    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }

    public function update(User $user, ?SongTheme $theme = null): bool
    {
        return $user->hasRole(RoleName::Admin->value);
    }
}
