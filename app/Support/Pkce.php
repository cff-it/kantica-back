<?php

namespace App\Support;

// PKCE (RFC 7636), méthode S256 : le condensé du vérificateur part avec la demande d'autorisation, le vérificateur avec
// l'échange du code. Un code intercepté ne s'échange pas sans lui
class Pkce
{
    public static function challenge(#[\SensitiveParameter] string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
