<?php

namespace App\DTOs\Auth;

/**
 * Issue d'une connexion par Google ou Facebook (KAN-2) : connecté (l'identité est déjà liée à un compte), ou une confirmation
 * à demander (aucun compte lié : l'identité attend sous un ticket que la personne crée son compte ou lie le sien).
 */
class SocialLoginResultDTO
{
    private function __construct(
        #[\SensitiveParameter]
        public readonly ?string $token,
        #[\SensitiveParameter]
        public readonly ?string $ticket,
        public readonly ?SocialIdentityDTO $identity,
        // Un compte Kantica porte déjà l'adresse donnée par le fournisseur
        public readonly bool $accountExists,
        // Ce compte peut être lié sans son mot de passe : le fournisseur fait foi pour l'adresse
        public readonly bool $linkWithoutPassword,
        // Un compte peut être créé : le fournisseur donne une adresse, qu'aucun compte ne porte
        public readonly bool $canRegister,
    ) {}

    public static function authenticated(#[\SensitiveParameter] string $token): self
    {
        return new self($token, null, null, false, false, false);
    }

    public static function confirmation(
        #[\SensitiveParameter] string $ticket,
        SocialIdentityDTO $identity,
        bool $accountExists,
        bool $linkWithoutPassword,
        bool $canRegister,
    ): self {
        return new self(null, $ticket, $identity, $accountExists, $linkWithoutPassword, $canRegister);
    }
}
