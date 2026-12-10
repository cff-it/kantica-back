<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialIdentityDTO;
use App\Models\User;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre une session sur le compte Kantica auquel une identité Google ou Facebook est liée (KAN-2) : son jeton de connexion.
 *
 * Le jeton est émis compte verrouillé, une fois relu que l'identité lui est toujours liée. Un nouveau mot de passe, la reprise
 * du compte ou une déliaison ferment les sessions du compte et retirent ses comptes liés : ils passent avant (pas de jeton) ou
 * après (le jeton part avec les autres), jamais entre le contrôle et l'émission. Sans cela, celui qu'on vient d'écarter du
 * compte y garderait une session ouverte au même instant.
 */
readonly class OpenSocialSessionAction
{
    public function __construct(
        private UserRepository $users,
        private SocialAccountRepository $accounts,
    ) {}

    /**
     * @return string|null le jeton de connexion ; null si l'identité n'est plus liée à ce compte
     */
    public function __invoke(User $user, SocialIdentityDTO $identity): ?string
    {
        return DB::transaction(function () use ($user, $identity): ?string {
            $locked = $this->users->findForUpdate($user->id);
            $account = $this->accounts->findForUser($locked, $identity->provider);

            if ($account?->provider_user_id !== $identity->providerUserId) {
                return null;
            }

            return $locked->createToken('api')->plainTextToken;
        });
    }
}
