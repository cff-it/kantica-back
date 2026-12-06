<?php

namespace App\DTOs\Auth;

use App\Enums\SocialProvider;

// Retour de Google ou Facebook (KAN-2) : le code d'autorisation et le `state`, transmis par l'écran de retour
class SocialCallbackDTO
{
    public function __construct(
        public readonly SocialProvider $provider,
        #[\SensitiveParameter]
        public readonly string $code,
        public readonly string $state,
    ) {}
}
