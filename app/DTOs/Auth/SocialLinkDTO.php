<?php

namespace App\DTOs\Auth;

// Liaison d'une identité en attente à un compte Kantica existant (KAN-2) : le ticket, et l'adresse et le mot de passe du
// compte quand il faut les prouver (absents quand le fournisseur fait foi pour l'adresse du compte)
class SocialLinkDTO
{
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $ticket,
        public readonly ?string $mail,
        #[\SensitiveParameter]
        public readonly ?string $password,
    ) {}
}
