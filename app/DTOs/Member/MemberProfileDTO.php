<?php

namespace App\DTOs\Member;

// Fiche saisie par le membre lui-même (inscription, « Modifier ma fiche ») : sans type de voix, saisi par qui gère les membres
// (KAN-116)
class MemberProfileDTO
{
    public function __construct(
        public readonly string $lastName,
        public readonly string $firstName,
        // Pupitre (S, A, T, B), null quand il n'est pas envoyé (compte validé, voir UserPolicy::updateOwnVoice)
        public readonly ?string $voiceGroup,
        public readonly string $phone,
    ) {}
}
