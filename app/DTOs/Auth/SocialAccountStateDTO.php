<?php

namespace App\DTOs\Auth;

use App\Enums\SocialProvider;
use App\Models\UserSocialAccount;

// Ligne de « Comptes liés » (KAN-2) : un fournisseur, et le compte qui y est lié s'il y en a un
class SocialAccountStateDTO
{
    public function __construct(
        public readonly SocialProvider $provider,
        // Le fournisseur a ses clés : on peut s'y lier et s'y connecter
        public readonly bool $available,
        public readonly ?UserSocialAccount $account,
        // Faux quand ce compte lié est le dernier moyen de se connecter
        public readonly bool $canUnlink,
    ) {}
}
