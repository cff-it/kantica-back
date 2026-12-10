<?php

namespace App\Services\Social;

use App\Enums\SocialProvider;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Models\UserSocialAccount;
use Illuminate\Support\Collection;

/**
 * Fournisseurs d'identité proposés (KAN-2) : ceux dont les deux clés sont définies (`config/services.php` : `GOOGLE_CLIENT_ID`
 * et `GOOGLE_CLIENT_SECRET`, `FACEBOOK_CLIENT_ID` et `FACEBOOK_CLIENT_SECRET`). Sans ses clés, un fournisseur n'existe pas
 * pour l'application : ses boutons sont masqués, ses routes répondent 404.
 */
class SocialProviders
{
    public function __construct(
        private readonly GoogleClient $google,
        private readonly FacebookClient $facebook,
    ) {}

    /**
     * @return list<SocialProvider>
     */
    public function enabled(): array
    {
        return array_values(array_filter(
            SocialProvider::cases(),
            fn (SocialProvider $provider) => $this->isEnabled($provider),
        ));
    }

    public function isEnabled(SocialProvider $provider): bool
    {
        return filled(config("services.{$provider->value}.client_id"))
            && filled(config("services.{$provider->value}.client_secret"));
    }

    /**
     * @throws SocialAuthException 404 pour un fournisseur sans clés
     */
    public function client(SocialProvider $provider): SocialProviderClient
    {
        if (!$this->isEnabled($provider)) {
            throw SocialAuthException::providerDisabled($provider);
        }

        return match ($provider) {
            SocialProvider::Google   => $this->google,
            SocialProvider::Facebook => $this->facebook,
        };
    }

    // Adresse où le fournisseur renvoie le navigateur : un écran du front, qui transmet ensuite le code à l'API. Construite
    // d'après la configuration (`kantica.front_url`), jamais d'après la requête : un en-tête `Host` ou `Origin` forgé
    // enverrait sinon le code vers un autre site. Chaque adresse est déclarée telle quelle chez le fournisseur
    public function redirectUri(SocialProvider $provider): string
    {
        return config('kantica.front_url').'/auth/'.$provider->value.'/callback';
    }

    /**
     * Le compte garde-t-il un moyen de se connecter sans le compte lié de ce fournisseur ? Un mot de passe, avec l'adresse qui
     * va avec, ou un autre compte lié dont le fournisseur est proposé.
     *
     * @param  Collection<int, UserSocialAccount>  $accounts  comptes liés du compte
     */
    public function leavesLoginMethod(User $user, Collection $accounts, SocialProvider $removed): bool
    {
        if ($user->mail !== null && $user->password !== null) {
            return true;
        }

        return $accounts->contains(
            fn (UserSocialAccount $account) => $account->provider !== $removed && $this->isEnabled($account->provider),
        );
    }
}
