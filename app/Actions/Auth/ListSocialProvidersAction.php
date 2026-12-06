<?php

namespace App\Actions\Auth;

use App\Enums\SocialProvider;
use App\Services\Social\SocialProviders;

// Fournisseurs d'identité proposés (KAN-2) : ceux qui ont leurs clés. Les écrans de connexion et d'inscription n'affichent
// que leurs boutons
readonly class ListSocialProvidersAction
{
    public function __construct(
        private SocialProviders $providers,
    ) {}

    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return array_map(fn (SocialProvider $provider) => $provider->value, $this->providers->enabled());
    }
}
