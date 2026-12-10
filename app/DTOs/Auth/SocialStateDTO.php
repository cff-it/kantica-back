<?php

namespace App\DTOs\Auth;

use App\Enums\SocialIntent;
use App\Enums\SocialProvider;

// Demande de connexion envoyée à Google ou Facebook (KAN-2) : le `state` et ce qui est gardé avec lui jusqu'au retour
class SocialStateDTO
{
    public function __construct(
        public readonly string $value,
        public readonly SocialProvider $provider,
        public readonly SocialIntent $intent,
        // Compte connecté qui a demandé une liaison ; null pour une connexion
        public readonly ?int $userId,
        // Adresse de retour envoyée au fournisseur : la même, à la lettre, doit accompagner l'échange du code
        public readonly string $redirectUri,
        // Vérificateur PKCE : seul son condensé part avec la demande, lui n'accompagne que l'échange du code
        #[\SensitiveParameter]
        public readonly string $codeVerifier,
        // Valeur que le jeton d'identité de Google doit rapporter (OpenID Connect)
        public readonly string $nonce,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider'      => $this->provider->value,
            'intent'        => $this->intent->value,
            'user_id'       => $this->userId,
            'redirect_uri'  => $this->redirectUri,
            'code_verifier' => $this->codeVerifier,
            'nonce'         => $this->nonce,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(string $value, array $data): self
    {
        return new self(
            value: $value,
            provider: SocialProvider::from($data['provider']),
            intent: SocialIntent::from($data['intent']),
            userId: $data['user_id'],
            redirectUri: $data['redirect_uri'],
            codeVerifier: $data['code_verifier'],
            nonce: $data['nonce'],
        );
    }
}
