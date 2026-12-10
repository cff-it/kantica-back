<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialAccountStateDTO;
use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\SocialAccountUnlinkedNotification;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use App\Services\Social\SocialProviders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

// Délie le compte Google ou Facebook du compte connecté (KAN-2). Refusé (409) quand c'est son dernier moyen de connexion : il
// lui faut un mot de passe, ou un autre compte lié dont le fournisseur est proposé. Le compte est verrouillé : deux déliaisons
// simultanées passent l'une après l'autre, la seconde est refusée. Les autres sessions du compte sont fermées : celui qui
// serait entré par le compte délié n'y reste pas (un jeton de connexion n'expire pas de lui-même), et « choisir un nouveau mot
// de passe, puis délier » suffit à reprendre un compte. Le compte reçoit un mail qui l'en informe. La session est relue compte
// verrouillé (revue de la PR) : fermée pendant qu'elle attendait le verrou, elle ne délie plus rien et ne ferme aucune session
readonly class UnlinkSocialAccountAction
{
    public function __construct(
        private UserRepository $users,
        private SocialAccountRepository $accounts,
        private SocialProviders $providers,
        private ListSocialAccountsAction $list,
    ) {}

    /**
     * @return list<SocialAccountStateDTO> « Comptes liés », à jour
     */
    public function __invoke(User $user, SocialProvider $provider): array
    {
        $removed = DB::transaction(function () use ($user, $provider): UserSocialAccount {
            $locked = $this->users->findForUpdate($user->id);

            if (!$this->users->sessionIsOpen($user)) {
                throw new AuthenticationException;
            }

            $accounts = $this->accounts->forUser($locked);
            $account = $accounts->first(fn (UserSocialAccount $account) => $account->provider === $provider);

            if ($account === null) {
                throw SocialAuthException::notLinked($provider);
            }

            if (!$this->providers->leavesLoginMethod($locked, $accounts, $provider)) {
                throw SocialAuthException::lastLoginMethod($provider);
            }

            $this->accounts->delete($account);
            $this->users->closeOtherSessions($locked, $this->currentTokenId($user));

            return $account;
        });

        $user->notify(new SocialAccountUnlinkedNotification($provider, $removed->email));

        return ($this->list)($user);
    }

    // Jeton présenté par la requête : la session depuis laquelle on délie reste ouverte
    private function currentTokenId(User $user): ?int
    {
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken && $token->exists ? $token->getKey() : null;
    }
}
