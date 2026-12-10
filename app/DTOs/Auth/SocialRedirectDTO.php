<?php

namespace App\DTOs\Auth;

// Départ vers Google ou Facebook (KAN-2) : l'adresse où envoyer le navigateur, et le `state` que l'écran garde pour le
// comparer à celui qui reviendra
class SocialRedirectDTO
{
    public function __construct(
        public readonly string $url,
        public readonly string $state,
    ) {}
}
