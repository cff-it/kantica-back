<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\User;
use App\Services\UserRightsService;

// Messes (KAN-21, US-16) : lecture pour les trois rôles ; création et modification avec le droit « modifier les messes »
// (KAN-114 ; avant, les trois rôles) ; le compte doit aussi être validé (middleware de la route). `view` et `update` prennent
// la messe en option, comme SongPolicy : aucun de ces droits n'en dépend, les routes les appellent avec la classe (403 avant
// tout 404). `delete`, lui, dépend de la messe : il ne s'appelle qu'avec elle (DeleteMassRequest)
class MassPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    public function view(User $user, ?Mass $mass = null): bool
    {
        return $this->viewAny($user);
    }

    // Création et duplication
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::EditMasses);
    }

    // Modification, éléments, composition, lectures et statut du programme
    public function update(User $user, ?Mass $mass = null): bool
    {
        return $this->rights->has($user, PermissionName::EditMasses);
    }

    // Animateurs d'une messe (KAN-26) : droit « régler les messes » (KAN-114 ; avant, le bureau et l'admin). Appelée avec la
    // classe : le refus 403 passe avant tout 404
    public function assignAnimators(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ConfigureMasses);
    }

    // Suppression : le créateur de la messe, s'il peut toujours modifier les messes, ou l'admin (décision du cadrage,
    // 30 novembre 2026). Une messe sans créateur (créée avant KAN-21, ou dont le compte a été supprimé) ne se supprime que
    // par l'admin
    public function delete(User $user, Mass $mass): bool
    {
        if ($user->hasRole(RoleName::Admin->value)) {
            return true;
        }

        return $mass->created_by !== null
            && $mass->created_by === $user->id
            && $this->rights->has($user, PermissionName::EditMasses);
    }
}
