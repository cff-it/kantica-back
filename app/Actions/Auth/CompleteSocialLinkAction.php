<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialAccountStateDTO;
use App\DTOs\Auth\SocialCallbackDTO;
use App\Enums\SocialIntent;
use App\Models\User;
use App\Services\Social\SocialProviders;
use App\Services\Social\SocialStateStore;

// Retour de Google ou Facebook après une demande de liaison depuis « Comptes liés » (KAN-2) : le `state` doit être celui du
// compte connecté, puis l'identité lui est liée. La personne est connectée et vient de s'identifier chez le fournisseur : pas
// d'autre confirmation. Identité déjà liée à un autre compte Kantica : 409, elle n'en change pas
readonly class CompleteSocialLinkAction
{
    public function __construct(
        private SocialProviders $providers,
        private SocialStateStore $states,
        private LinkSocialIdentityAction $link,
        private ListSocialAccountsAction $list,
    ) {}

    /**
     * @return list<SocialAccountStateDTO> « Comptes liés », à jour
     */
    public function __invoke(User $user, SocialCallbackDTO $dto): array
    {
        $client = $this->providers->client($dto->provider);
        $state = $this->states->consume($dto->state, $dto->provider, SocialIntent::Link, $user->id);

        ($this->link)($user, $client->identity($dto->code, $state));

        return ($this->list)($user);
    }
}
