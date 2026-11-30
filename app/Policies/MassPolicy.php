<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;

// Messes (KAN-21, US-16) : lecture, création et modification pour les trois rôles ; le compte doit aussi être validé
// (middleware de la route). `view` et `update` prennent la messe en option, comme SongPolicy : aucun de ces droits n'en
// dépend, les routes les appellent avec la classe (403 avant tout 404). `delete`, lui, dépend de la messe : il ne s'appelle
// qu'avec elle (DeleteMassRequest). Avant KAN-21, aucune route n'appelait cette Policy, qui réservait la création et la
// modification à un rôle « responsable » absent de RoleName
class MassPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value, RoleName::Member->value,]);
    }

    public function view(User $user, ?Mass $mass = null): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ?Mass $mass = null): bool
    {
        return $this->viewAny($user);
    }

    // Animateurs d'une messe (KAN-26, décision du cadrage du 1er décembre 2026) : la secrétaire et l'admin, qui choisissent
    // dans la liste des membres. Appelée avec la classe : le refus 403 passe avant tout 404
    public function assignAnimators(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Secretary->value,]);
    }

    // Suppression : le créateur de la messe ou l'admin (décision du cadrage, 30 novembre 2026). Une messe sans créateur
    // (créée avant KAN-21, ou dont le compte a été supprimé) ne se supprime que par l'admin
    public function delete(User $user, Mass $mass): bool
    {
        if ($user->hasRole(RoleName::Admin->value)) {
            return true;
        }

        return $this->viewAny($user) && $mass->created_by !== null && $mass->created_by === $user->id;
    }
}
