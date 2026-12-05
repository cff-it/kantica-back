<?php

namespace App\DTOs\Auth;

use App\Models\User;

// Compte connecté (`GET /api/me`) et ses droits (KAN-114) : le front montre ou masque ses boutons et ses écrans d'après eux.
// `choirMember` (KAN-117) : faux pour le compte administrateur originel, qui n'est pas un choriste
class CurrentUserDTO
{
    /**
     * @param  list<string>  $rights  noms des droits, dans l'ordre de PermissionName
     */
    public function __construct(
        public readonly User $user,
        public readonly array $rights,
        public readonly bool $choirMember,
    ) {}
}
