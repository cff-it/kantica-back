<?php

namespace App\Repositories;

use App\DTOs\Auth\SocialIdentityDTO;
use App\Enums\SocialProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use Illuminate\Database\Eloquent\Collection;

// Comptes Google et Facebook liés aux comptes Kantica (KAN-2)
class SocialAccountRepository
{
    // Le compte lié à cette identité, avec son compte Kantica ; null si elle n'est liée à personne. Une identité se cherche
    // par son identifiant chez le fournisseur, jamais par son adresse
    public function findByIdentity(SocialProvider $provider, string $providerUserId): ?UserSocialAccount
    {
        return UserSocialAccount::with('user')
            ->where('provider', $provider->value)
            ->where('provider_user_id', $providerUserId)
            ->first();
    }

    /**
     * @return Collection<int, UserSocialAccount>
     */
    public function forUser(User $user): Collection
    {
        return UserSocialAccount::where('user_id', $user->id)->orderBy('id')->get();
    }

    public function findForUser(User $user, SocialProvider $provider): ?UserSocialAccount
    {
        return UserSocialAccount::where('user_id', $user->id)->where('provider', $provider->value)->first();
    }

    public function create(User $user, SocialIdentityDTO $identity): UserSocialAccount
    {
        return UserSocialAccount::create([
            'user_id'          => $user->id,
            'provider'         => $identity->provider,
            'provider_user_id' => $identity->providerUserId,
            'email'            => $identity->email,
            'name'             => $identity->name,
        ]);
    }

    // Adresse et nom affichés dans « Comptes liés », remis à ceux du fournisseur à chaque connexion. Rien n'est écrit s'ils
    // n'ont pas changé
    public function refreshDetails(UserSocialAccount $account, SocialIdentityDTO $identity): void
    {
        $account->fill(['email' => $identity->email, 'name' => $identity->name,]);

        if ($account->isDirty()) {
            $account->save();
        }
    }

    public function delete(UserSocialAccount $account): void
    {
        $account->delete();
    }

    public function deleteForUser(User $user): void
    {
        UserSocialAccount::where('user_id', $user->id)->delete();
    }
}
