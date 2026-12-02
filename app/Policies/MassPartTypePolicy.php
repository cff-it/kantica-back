<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

// Structure des messes de la chorale (KAN-107, éléments `MassPartType`). Les routes appellent la Policy avec la classe
class MassPartTypePolicy
{
    // Les trois rôles la lisent : la modification d'une messe y choisit les éléments à ajouter (KAN-107, second temps)
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    // Réglée par l'admin et la secrétaire (décision du cadrage du lot 6), dans « Réglages des messes »
    public function update(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value,]);
    }
}
