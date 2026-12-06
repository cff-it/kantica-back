<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialAccountStateDTO;
use App\Enums\SocialProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Repositories\SocialAccountRepository;
use App\Services\Social\SocialProviders;

// « Comptes liés » du compte connecté (KAN-2) : une ligne par fournisseur proposé, avec le compte qui y est lié. Un
// fournisseur qui n'a plus ses clés n'est listé que s'il porte encore un compte lié, pour qu'on puisse le délier
readonly class ListSocialAccountsAction
{
    public function __construct(
        private SocialAccountRepository $accounts,
        private SocialProviders $providers,
    ) {}

    /**
     * @return list<SocialAccountStateDTO>
     */
    public function __invoke(User $user): array
    {
        $accounts = $this->accounts->forUser($user);
        $states = [];

        foreach (SocialProvider::cases() as $provider) {
            $account = $accounts->first(fn (UserSocialAccount $account) => $account->provider === $provider);
            $available = $this->providers->isEnabled($provider);

            if ($account === null && !$available) {
                continue;
            }

            $states[] = new SocialAccountStateDTO(
                provider: $provider,
                available: $available,
                account: $account,
                canUnlink: $account !== null && $this->providers->leavesLoginMethod($user, $accounts, $provider),
            );
        }

        return $states;
    }
}
