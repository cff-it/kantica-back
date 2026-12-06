<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\SocialIdentityDTO;
use App\Exceptions\SocialAuthException;
use App\Models\User;
use App\Notifications\SocialAccountLinkedNotification;
use App\Repositories\SocialAccountRepository;
use App\Repositories\UserRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lie une identité Google ou Facebook à un compte Kantica (KAN-2). Appelée une fois que la personne a prouvé qu'elle tient ce
 * compte : par son mot de passe, par sa session (« Comptes liés »), ou par le fournisseur seul quand il fait foi pour l'adresse
 * du compte (`$provenByProvider`).
 *
 * - Une identité n'est liée qu'à un compte, et n'en change jamais d'elle-même : liée ailleurs, 409.
 * - Un compte n'a qu'un compte lié par fournisseur : 409 s'il en a déjà un autre.
 * - Adresse du compte jamais vérifiée, et le fournisseur fait foi pour elle : elle devient vérifiée. Si la personne n'a prouvé
 *   le compte que par le fournisseur, tout ce qui permettait d'y entrer avant est retiré (UserRepository::takeOverUnverified) :
 *   quelqu'un a pu créer le compte avec l'adresse d'un autre, en attendant qu'il s'y connecte.
 * - Le compte reçoit un mail qui l'en informe.
 *
 * Le compte est verrouillé : ses moyens de connexion changent l'un après l'autre.
 */
readonly class LinkSocialIdentityAction
{
    public function __construct(
        private UserRepository $users,
        private SocialAccountRepository $accounts,
    ) {}

    public function __invoke(User $user, SocialIdentityDTO $identity, bool $provenByProvider = false): void
    {
        try {
            $linked = DB::transaction(fn (): bool => $this->link($user->id, $identity, $provenByProvider));
        } catch (UniqueConstraintViolationException) {
            // Course : l'identité liée ailleurs entre la lecture et l'écriture (les index uniques font foi)
            throw SocialAuthException::identityAlreadyLinked($identity->provider);
        }

        if ($linked) {
            $user->notify(new SocialAccountLinkedNotification($identity->provider, $identity->email));
        }
    }

    // Faux quand l'identité était déjà liée à ce compte (demande envoyée deux fois) : rien n'est écrit
    private function link(int $userId, SocialIdentityDTO $identity, bool $provenByProvider): bool
    {
        $user = $this->users->findForUpdate($userId);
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

    // Le fournisseur fait foi pour l'adresse de ce compte : la tenir chez lui, c'est tenir celle du compte
    private function provesAddress(SocialIdentityDTO $identity, User $user): bool
    {
        return $identity->emailTrusted
            && $identity->email !== null
            && $user->mail !== null
            && Str::lower($identity->email) === Str::lower($user->mail);
    }
}
