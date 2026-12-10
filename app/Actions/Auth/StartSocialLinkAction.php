<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialRedirectDTO;
use App\Enums\SocialIntent;
use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Repositories\SocialAccountRepository;
use App\Services\Social\SocialProviders;
use App\Services\Social\SocialStateStore;

// Départ vers Google ou Facebook depuis « Comptes liés » (KAN-2), pour lier un compte du fournisseur au compte connecté. Le
// `state` porte le compte : son retour ne vaut que pour lui. Refusé avant tout départ si le compte a déjà un compte lié chez
// ce fournisseur (409)
readonly class StartSocialLinkAction
{
    public function __construct(
        private SocialProviders $providers,
        private SocialStateStore $states,
        private SocialAccountRepository $accounts,
    ) {}

    public function __invoke(User $user, SocialProvider $provider): SocialRedirectDTO
    {
        $client = $this->providers->client($provider);

        if ($this->accounts->findForUser($user, $provider) !== null) {
            throw SocialAuthException::providerAlreadyLinked($provider);
        }

        $state = $this->states->issue($provider, SocialIntent::Link, $user->id, $this->providers->redirectUri($provider));

        return new SocialRedirectDTO($client->authorizationUrl($state, false), $state->value);
    }
}
