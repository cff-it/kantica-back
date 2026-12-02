<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

// Réglages de la chorale (KAN-106 : heure habituelle des messes). Les routes appellent la Policy avec la classe
class ChoirSettingPolicy
{
    // Les trois rôles les lisent : la création d'une messe propose l'heure habituelle
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    // Réglés par l'admin et la secrétaire (« admin et bureau », ticket KAN-106), dans « Réglages des messes »
    public function update(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value,]);
    }
}
