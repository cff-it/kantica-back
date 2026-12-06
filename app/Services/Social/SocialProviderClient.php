<?php

namespace App\Services\Social;

use App\DTOs\Auth\SocialIdentityDTO;
use App\DTOs\Auth\SocialStateDTO;
use App\Exceptions\SocialAuthException;

// Client d'un fournisseur d'identité (KAN-2) : flux « code d'autorisation » d'OAuth 2.0, par redirection de toute la page. Le
// fournisseur revient sur le front, qui transmet le code et le `state` à l'API ; le secret du client ne quitte jamais le back
interface SocialProviderClient
{
    // Adresse du fournisseur où envoyer le navigateur. `$rerequest` redemande une permission déjà refusée (l'adresse, chez
    // Facebook)
    public function authorizationUrl(SocialStateDTO $state, bool $rerequest): string;

    /**
     * Échange le code d'autorisation contre l'identité du compte. Le jeton reçu du fournisseur ne sert qu'à cela : il n'est
     * ni rendu ni gardé.
     *
     * @throws SocialAuthException le fournisseur refuse le code, ne répond pas, ou répond autre chose qu'une identité
     */
    public function identity(#[\SensitiveParameter] string $code, SocialStateDTO $state): SocialIdentityDTO;
}
