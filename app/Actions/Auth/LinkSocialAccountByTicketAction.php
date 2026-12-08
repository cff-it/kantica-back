<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialIdentityDTO;
use App\DTOs\Auth\SocialLinkDTO;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\Social\SocialTicketStore;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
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
 *
 * Les mots de passe faux sont aussi comptés par adresse visée (revue de la PR) : un ticket s'obtient à volonté avec son propre
 * compte Google ou Facebook, et la limite d'appels de la route compte par adresse IP, commune à tout le monde derrière un
 * proxy. Dix mots de passe faux en quinze minutes pour une adresse, quels que soient les tickets : elle attend la fin de ce
 * délai (429), même avec le bon mot de passe. L'adresse est comptée qu'un compte la porte ou non, sans tenir compte de la
 * casse : le refus ne dit pas si elle a un compte.
 */
readonly class LinkSocialAccountByTicketAction
{
    public const string INVALID_CREDENTIALS = 'Adresse email ou mot de passe incorrect.';

    public const int MAX_FAILURES_PER_ADDRESS = 10;

    public const int FAILURES_WINDOW_SECONDS = 900;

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
        $attempts = $this->attemptsKey($dto->mail);

        if (RateLimiter::tooManyAttempts($attempts, self::MAX_FAILURES_PER_ADDRESS)) {
            throw SocialAuthException::tooManyPasswordAttempts(RateLimiter::availableIn($attempts));
        }

        $user = $this->users->findByMail($dto->mail);

        if (!$this->passwordMatches($dto->password, $user)) {
            RateLimiter::hit($attempts, self::FAILURES_WINDOW_SECONDS);

            if ($this->tickets->recordFailure($dto->ticket)) {
                throw SocialAuthException::tooManyAttempts();
            }

            throw ValidationException::withMessages(['password' => self::INVALID_CREDENTIALS,]);
        }

        RateLimiter::clear($attempts);

        return $user;
    }

    // Clé du compteur des mots de passe faux d'une adresse. Son empreinte, en minuscules : l'adresse n'est pas écrite dans le
    // cache, et changer sa casse ne donne pas d'essais en plus
    private function attemptsKey(string $mail): string
    {
        return 'social-link-password:'.hash('sha256', Str::lower($mail));
    }

    // Un hachage est calculé dans tous les cas, même quand aucun compte ne porte l'adresse ou que le compte n'a pas de mot de
    // passe (créé par un fournisseur) : la durée de la réponse ne dit pas si l'adresse a un compte (revue de la PR)
    private function passwordMatches(#[\SensitiveParameter] string $password, ?User $user): bool
    {
        if ($user?->password === null) {
            Hash::make($password);

            return false;
        }

        return Hash::check($password, $user->password);
    }

    private function accountOfTrustedAddress(SocialIdentityDTO $identity): User
    {
        $user = $identity->emailTrusted && $identity->email !== null
            ? $this->users->findByMailIgnoringCase($identity->email)
            : null;

        return $user ?? throw SocialAuthException::passwordRequired();
    }
}
