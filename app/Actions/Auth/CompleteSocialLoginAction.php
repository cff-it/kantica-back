<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialCallbackDTO;
use App\DTOs\Auth\SocialLoginResultDTO;
use App\Enums\SocialIntent;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use App\Services\Social\SocialProviders;
use App\Services\Social\SocialStateStore;
use App\Services\Social\SocialTicketStore;

/**
 * Retour de Google ou Facebook après une demande de connexion (KAN-2). Le `state` est consommé, le code échangé contre
 * l'identité, puis :
 *
 * - l'identité est déjà liée à un compte Kantica : connexion, comme avec un mot de passe (un compte en attente de validation
 *   reste en attente). Le jeton est émis compte verrouillé (OpenSocialSessionAction) : déliée au même instant, l'identité
 *   n'ouvre pas de session, et la personne confirme comme pour une première connexion ;
 * - sinon, rien n'est créé ni lié ici : l'identité attend sous un ticket, et l'écran demande à la personne de créer son compte
 *   ou de lier le sien. **Un compte existant n'est jamais lié sans cette confirmation**, même quand il porte la même adresse.
 *
 * Un compte se reconnaît à l'identifiant de l'identité chez le fournisseur, jamais à son adresse ; l'adresse ne sert qu'à dire
 * à l'écran quoi proposer.
 */
readonly class CompleteSocialLoginAction
{
    public function __construct(
        private SocialProviders $providers,
        private SocialStateStore $states,
        private SocialTicketStore $tickets,
        private SocialAccountRepository $accounts,
        private UserRepository $users,
        private OpenSocialSessionAction $openSession,
    ) {}

    public function __invoke(SocialCallbackDTO $dto): SocialLoginResultDTO
    {
        $client = $this->providers->client($dto->provider);
        $state = $this->states->consume($dto->state, $dto->provider, SocialIntent::Login, null);
        $identity = $client->identity($dto->code, $state);

        $account = $this->accounts->findByIdentity($identity->provider, $identity->providerUserId);

        if ($account !== null) {
            $this->accounts->refreshDetails($account, $identity);
            $token = ($this->openSession)($account->user, $identity);

            if ($token !== null) {
                return SocialLoginResultDTO::authenticated($token);
            }
        }

        $existing = $identity->email === null ? null : $this->users->findByMailIgnoringCase($identity->email);

        return SocialLoginResultDTO::confirmation(
            ticket: $this->tickets->issue($identity),
            identity: $identity,
            accountExists: $existing !== null,
            // Sans mot de passe seulement quand le fournisseur fait foi pour l'adresse du compte
            linkWithoutPassword: $existing !== null && $identity->emailTrusted,
            canRegister: $existing === null && $identity->email !== null,
        );
    }
}
