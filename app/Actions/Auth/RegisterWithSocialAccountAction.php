<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\RegisteredUserDTO;
use App\DTOs\Auth\SocialIdentityDTO;
use App\Enums\RoleName;
use App\Exceptions\SocialAuthException;
use App\Repositories\MemberProfileRepository;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use App\Services\Social\SocialTicketStore;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Création d'un compte Kantica depuis une identité Google ou Facebook en attente (KAN-2), une fois que la personne l'a
 * demandée (« Créer mon compte »).
 *
 * Le compte suit le parcours d'une inscription : en attente de validation par le bureau, rôle Membre, fiche à remplir (son nom
 * et son prénom sont repris du fournisseur, la personne les corrige sur sa fiche). Il n'a pas de mot de passe : il se connecte
 * par son fournisseur, et peut en choisir un par « Mot de passe oublié ». Son adresse, en minuscules, est tenue pour vérifiée
 * quand le fournisseur fait foi pour elle ; sinon le mail de vérification part, comme à l'inscription.
 *
 * Refusé sans adresse (Facebook), et si un compte porte déjà cette adresse : il se lie, il ne se double pas.
 */
readonly class RegisterWithSocialAccountAction
{
    public function __construct(
        private SocialTicketStore $tickets,
        private UserRepository $users,
        private SocialAccountRepository $accounts,
        private MemberProfileRepository $profiles,
    ) {}

    public function __invoke(#[\SensitiveParameter] string $ticket): RegisteredUserDTO
    {
        $identity = $this->tickets->find($ticket);

        if ($identity->email === null) {
            throw SocialAuthException::emailMissing($identity->provider);
        }

        try {
            $registered = DB::transaction(fn (): RegisteredUserDTO => $this->register($identity));
        } catch (UniqueConstraintViolationException) {
            // Course : l'adresse ou l'identité prise entre la lecture et l'écriture (les index uniques font foi)
            throw SocialAuthException::emailTaken();
        }

        $this->tickets->forget($ticket);

        // Mail de vérification de l'adresse (listener natif de Laravel), qui ne part que si elle n'est pas déjà vérifiée
        event(new Registered($registered->user));

        return $registered;
    }

    private function register(SocialIdentityDTO $identity): RegisteredUserDTO
    {
        if ($this->accounts->findByIdentity($identity->provider, $identity->providerUserId) !== null) {
            throw SocialAuthException::identityAlreadyLinked($identity->provider);
        }

        if ($this->users->findByMailIgnoringCase($identity->email) !== null) {
            throw SocialAuthException::emailTaken();
        }

        $user = $this->users->createFromProvider(
            mail: Str::lower($identity->email),
            lastName: $identity->lastName === null ? null : mb_substr($identity->lastName, 0, 100),
            mailVerified: $identity->emailTrusted,
        );

        $user->assignRole(RoleName::Member->value);
        $this->profiles->replaceFirstnames($user, $this->firstNames($identity));
        $this->accounts->create($user, $identity);

        return new RegisteredUserDTO(
            user: $user->load('roles'),
            token: $user->createToken('api')->plainTextToken,
        );
    }

    /**
     * Un mot du prénom = un prénom, comme sur la fiche (UpdateOwnProfileAction), dans la limite de ses 100 caractères.
     *
     * @return list<string>
     */
    private function firstNames(SocialIdentityDTO $identity): array
    {
        $firstName = mb_substr($identity->firstName ?? '', 0, 100);

        return array_values(array_filter(explode(' ', $firstName), fn (string $word) => $word !== ''));
    }
}
