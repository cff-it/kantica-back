<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialIdentityDTO;
use App\Enums\SocialLinkProof;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Notifications\SocialAccountLinkedNotification;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lie une identité Google ou Facebook à un compte Kantica (KAN-2). Appelée une fois que la personne a prouvé qu'elle tient ce
 * compte (`SocialLinkProof`) : par son mot de passe, par sa session (« Comptes liés »), ou par le fournisseur seul quand il
 * fait foi pour l'adresse du compte.
 *
 * - Une identité n'est liée qu'à un compte, et n'en change jamais d'elle-même : liée ailleurs, 409.
 * - Un compte n'a qu'un compte lié par fournisseur : 409 s'il en a déjà un autre.
 * - Adresse du compte jamais vérifiée, et le fournisseur fait foi pour elle : elle devient vérifiée. Si la personne n'a prouvé
 *   le compte que par le fournisseur, tout ce qui permettait d'y entrer avant est retiré (UserRepository::takeOverUnverified) :
 *   quelqu'un a pu créer le compte avec l'adresse d'un autre, en attendant qu'il s'y connecte.
 * - Le compte reçoit un mail qui l'en informe.
 *
 * Le compte est verrouillé : ses moyens de connexion changent l'un après l'autre. **La preuve, donnée avant le verrou, est
 * relue sur le compte verrouillé** (revue de la PR) : un nouveau mot de passe, la reprise du compte ou une déliaison ont pu
 * passer entre-temps, qui retirent ce qui permettait d'y entrer. Sans cela, celui qu'on vient d'écarter du compte y lierait son
 * identité juste après. Mot de passe changé : même refus qu'un mot de passe faux (422) ; session fermée : 401.
 */
readonly class LinkSocialIdentityAction
{
    public const string INVALID_CREDENTIALS = 'Adresse email ou mot de passe incorrect.';

    public function __construct(
        private UserRepository $users,
        private SocialAccountRepository $accounts,
    ) {}

    /**
     * @param  User  $user  le compte tel qu'il a été lu quand la preuve a été vérifiée
     */
    public function __invoke(User $user, SocialIdentityDTO $identity, SocialLinkProof $proof): void
    {
        try {
            $linked = DB::transaction(fn (): bool => $this->link($user, $identity, $proof));
        } catch (UniqueConstraintViolationException) {
            // Course : l'identité liée ailleurs entre la lecture et l'écriture (les index uniques font foi)
            throw SocialAuthException::identityAlreadyLinked($identity->provider);
        }

        if ($linked) {
            $user->notify(new SocialAccountLinkedNotification($identity->provider, $identity->email));
        }
    }

    // Faux quand l'identité était déjà liée à ce compte (demande envoyée deux fois) : rien n'est écrit
    private function link(User $proven, SocialIdentityDTO $identity, SocialLinkProof $proof): bool
    {
        $user = $this->users->findForUpdate($proven->id);

        if (!$this->stillProven($proof, $proven, $user)) {
            throw $proof === SocialLinkProof::Session
                ? new AuthenticationException
                : ValidationException::withMessages(['password' => self::INVALID_CREDENTIALS,]);
        }

        $provenByProvider = $proof === SocialLinkProof::Provider;
        $provesAddress = $this->provesAddress($identity, $user);

        // Garde-fou : sans mot de passe ni session, seul un fournisseur qui fait foi pour l'adresse du compte le désigne
        if ($provenByProvider && !$provesAddress) {
            throw SocialAuthException::passwordRequired();
        }

        $existing = $this->accounts->findByIdentity($identity->provider, $identity->providerUserId);

        if ($existing !== null && $existing->user_id === $user->id) {
            return false;
        }

        if ($existing !== null) {
            throw SocialAuthException::identityAlreadyLinked($identity->provider);
        }

        // La reprise passe avant la règle « un compte par fournisseur » : elle retire aussi le compte du même fournisseur que
        // celui qui a créé le compte y aurait lié, et qui interdirait sinon à la personne d'y entrer
        if ($provenByProvider && !$user->hasVerifiedEmail()) {
            $this->users->takeOverUnverified($user);
        }

        if ($this->accounts->findForUser($user, $identity->provider) !== null) {
            throw SocialAuthException::providerAlreadyLinked($identity->provider);
        }

        if ($provesAddress && !$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $this->accounts->create($user, $identity);

        return true;
    }

    // La preuve tient encore sur le compte verrouillé
    private function stillProven(SocialLinkProof $proof, User $proven, User $locked): bool
    {
        return match ($proof) {
            // Le mot de passe vérifié est toujours celui du compte
            SocialLinkProof::Password => $locked->password !== null && $locked->password === $proven->password,
            // La session de la requête n'a pas été fermée
            SocialLinkProof::Session => $this->users->sessionIsOpen($proven),
            // Rien à relire : l'adresse dont le fournisseur fait foi est comparée, plus bas, à celle du compte verrouillé
            SocialLinkProof::Provider => true,
        };
    }

    // Le fournisseur fait foi pour l'adresse de ce compte : la tenir chez lui, c'est tenir celle du compte
    private function provesAddress(SocialIdentityDTO $identity, User $user): bool
    {
        return $identity->emailTrusted
            && $identity->email !== null
            && $user->mail !== null
            && Str::lower($identity->email) === Str::lower($user->mail);
    }
}
