<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialRedirectDTO;
use App\Enums\SocialIntent;
use App\Enums\SocialProvider;
use App\Services\Social\SocialProviders;
use App\Services\Social\SocialStateStore;

// Départ vers Google ou Facebook depuis l'écran de connexion ou d'inscription (KAN-2) : crée le `state` de la demande et rend
// l'adresse du fournisseur où envoyer le navigateur. Fournisseur sans clés : 404
readonly class StartSocialLoginAction
{
    public function __construct(
        private SocialProviders $providers,
        private SocialStateStore $states,
    ) {}

    public function __invoke(SocialProvider $provider, bool $rerequest = false): SocialRedirectDTO
    {
        $client = $this->providers->client($provider);
        $state = $this->states->issue($provider, SocialIntent::Login, null, $this->providers->redirectUri($provider));

        return new SocialRedirectDTO($client->authorizationUrl($state, $rerequest), $state->value);
    }
}
