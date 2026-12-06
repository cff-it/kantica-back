<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialIdentityDTO;
use App\DTOs\Auth\SocialLinkDTO;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\Social\SocialTicketStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Liaison d'une identité Google ou Facebook en attente à un compte Kantica existant, depuis l'écran de retour du fournisseur
 * (KAN-2), puis connexion à ce compte. La personne prouve qu'elle tient le compte :
 *
 * - par son adresse et son mot de passe, comme à la connexion (cinq mots de passe faux détruisent le ticket) ;
 * - sans mot de passe, seulement si le fournisseur fait foi pour l'adresse du compte (Google, adresse Gmail ou Workspace) :
 *   le compte est alors celui de cette adresse, et la personne l'a confirmé à l'écran.
 *
 * Facebook, ou Google pour une autre adresse, ne suffisent jamais : le mot de passe est demandé.
 */
readonly class LinkSocialAccountByTicketAction
{
    public const string INVALID_CREDENTIALS = 'Adresse email ou mot de passe incorrect.';

    public function __construct(
        private SocialTicketStore $tickets,
        private UserRepository $users,
        private LinkSocialIdentityAction $link,
    ) {}

    // Jeton de connexion du compte lié
    public function __invoke(SocialLinkDTO $dto): string
    {
        $identity = $this->tickets->find($dto->ticket);
        $withPassword = $dto->mail !== null && $dto->password !== null;
        $user = $withPassword ? $this->accountOfCredentials($dto) : $this->accountOfTrustedAddress($identity);

        ($this->link)($user, $identity, provenByProvider: !$withPassword);

        $this->tickets->forget($dto->ticket);

        // Après la liaison : elle retire les jetons d'un compte dont l'adresse n'avait jamais été vérifiée
        return $user->createToken('api')->plainTextToken;
    }

    private function accountOfCredentials(SocialLinkDTO $dto): User
    {
        $user = $this->users->findByMail($dto->mail);

        if ($user === null || !Hash::check($dto->password, $user->password)) {
            if ($this->tickets->recordFailure($dto->ticket)) {
                throw SocialAuthException::tooManyAttempts();
            }

            throw ValidationException::withMessages(['password' => self::INVALID_CREDENTIALS,]);
        }

        return $user;
    }

    private function accountOfTrustedAddress(SocialIdentityDTO $identity): User
    {
        $user = $identity->emailTrusted && $identity->email !== null
            ? $this->users->findByMailIgnoringCase($identity->email)
            : null;

        return $user ?? throw SocialAuthException::passwordRequired();
    }
}
