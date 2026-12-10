<?php

namespace App\Repositories;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Enums\VoicePart;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;

class UserRepository
{
    // Membres actifs triés par nom, éventuellement d'une seule voix. Ne font pas partie des membres : les comptes en
    // attente et le compte administrateur originel (compte technique, identifié par SUPER_ADMIN_MAIL). Un compte sans email
    // en fait partie (`!=` n'est jamais vrai face à NULL, d'où le `whereNull`).
    // Requête commune à l'export et à la liste du bureau (US-08).
    public function members(?VoicePart $voice = null): Collection
    {
        $superAdminMail = config('kantica.super_admin.mail');

        return User::with(['firstnames', 'profile.voiceGroup', 'profile.voice',])
            ->where('status', UserStatus::Active->value)
            ->when(filled($superAdminMail), fn ($query) => $query->where(
                fn ($mails) => $mails->whereNull('mail')->orWhere('mail', '!=', $superAdminMail),
            ))
            ->when($voice, fn ($query) => $query->whereHas(
                'profile.voiceGroup',
                fn ($groups) => $groups->where('abbreviation', $voice->value),
            ))
            ->orderBy('last_name')
            ->orderBy('id')
            ->get();
    }

    // Identifiant du compte désigné par l'UUID d'une adresse (KAN-113), null s'il n'existe pas. Une valeur qui n'est pas un
    // UUID n'est pas cherchée : sous PostgreSQL, la comparaison avec la colonne `uuid` finirait en erreur 500
    public function idForUuid(string $uuid): ?int
    {
        if (!Str::isUuid($uuid)) {
            return null;
        }

        $id = User::query()->where('uuid', Str::lower($uuid))->value('id');

        return $id === null ? null : (int) $id;
    }

    // Compte seul, sans relation : pour vérifier qu'il existe (404 sinon) avant une écriture ciblée
    public function findPlainById(int $id): User
    {
        return User::findOrFail($id);
    }

    public function findById(int $id): User
    {
        return User::with(['firstnames', 'profile.voiceGroup', 'profile.voice',])->findOrFail($id);
    }

    // Fiche de recensement complète (écran « Modifier la fiche ») : en plus de findById(), les sacrements, l'engagement
    // et le contact d'urgence, qui ne sont pas nécessaires ailleurs, et le rôle (ligne « Rôle » de la fiche, KAN-35)
    public function findRecordById(int $id): User
    {
        return User::with([
            'roles',
            'firstnames',
            'profile.voiceGroup',
            'profile.voice',
            'sacraments',
            'engagement',
            'emergencyContacts',
            // Commissions du membre (KAN-114), affichées sur sa fiche
            'commissions',
            // Externes rattachés au membre (KAN-115), listés sur sa fiche
            'externals',
        ])->findOrFail($id);
    }

    public function findWithRolesById(int $id): User
    {
        return User::with(['firstnames', 'roles',])->findOrFail($id);
    }

    // Comptes de « Gestion des rôles » (US-25), comptes en attente compris. Le compte administrateur originel (compte
    // technique, identifié par SUPER_ADMIN_MAIL) n'y figure pas, comme dans la liste des membres.
    public function allWithRoles(): Collection
    {
        $superAdminMail = config('kantica.super_admin.mail');

        // Comparaison sans tenir compte de la casse, comme isSuperAdmin() : SUPER_ADMIN_MAIL peut différer de l'email
        // enregistré par la casse (sensible sous PostgreSQL). Un compte sans email reste listé (`<>` n'est jamais vrai face
        // à NULL, d'où le `whereNull`)
        return User::with(['firstnames', 'roles',])
            ->when(
                filled($superAdminMail),
                fn ($query) => $query->where(fn ($mails) => $mails
                    ->whereNull('mail')
                    ->orWhereRaw('lower(mail) <> ?', [Str::lower($superAdminMail),])),
            )
            ->get();
    }

    public function isSuperAdmin(User $user): bool
    {
        $superAdminMail = config('kantica.super_admin.mail');

        // Un compte sans email n'est jamais le compte originel
        return filled($superAdminMail) && $user->mail !== null && Str::lower($user->mail) === Str::lower($superAdminMail);
    }

    // À appeler au début d'une transaction, avant toute lecture des rôles : la ligne du rôle Admin reste verrouillée
    // jusqu'à la fin de la transaction, les changements de rôle passent donc l'un après l'autre et chacun relit des
    // rôles à jour (sans effet sous SQLite, qui sérialise déjà les écritures). La ligne existe toujours : les rôles
    // sont créés par SyncRolesAction à chaque déploiement (sans elle, il n'y aurait aucun admin à protéger)
    public function lockRoleChanges(): void
    {
        Role::where('name', RoleName::Admin->value)->lockForUpdate()->first();
    }

    public function countAdmins(): int
    {
        return User::role(RoleName::Admin->value)->count();
    }

    // Un seul rôle par compte : remplace tous les rôles existants
    public function syncRole(User $user, RoleName $role): void
    {
        $user->syncRoles([$role->value,]);
    }

    /**
     * Préférences du compte (KAN-103), lues compte verrouillé : à appeler dans une transaction, avant de les réécrire
     *
     * @return array<string, mixed>|null
     */
    public function preferencesForUpdate(User $user): ?array
    {
        return User::query()->lockForUpdate()->findOrFail($user->id)->preferences;
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    public function savePreferences(User $user, array $preferences): void
    {
        $user->forceFill(['preferences' => $preferences,])->save();
    }

    // Nouveau mot de passe, déjà haché (mot de passe oublié, KAN-85). Les jetons de connexion du compte sont retirés : un appareil
    // perdu, ou quelqu'un qui connaissait l'ancien mot de passe, n'y a plus accès.
    // KAN-2 : ses comptes Google et Facebook liés partent aussi (vrai s'il en avait). Le lien du mail prouve que la personne
    // tient la boîte du compte ; rien ne dit qui avait lié ces comptes : quelqu'un entré avec l'ancien mot de passe ou par une
    // session ouverte, ou qui aurait créé le compte avec cette adresse avant elle. « Mot de passe oublié » suffit ainsi à
    // reprendre un compte, comme avant les comptes liés ; ils se lient de nouveau ensuite, en une confirmation.
    // Pour la même raison, une adresse jamais vérifiée le devient : le mot de passe du compte est désormais celui de la
    // personne qui tient sa boîte, et une liaison par Google seul ne le lui retirera pas (takeOverUnverified)
    public function resetPassword(User $user, string $hashedPassword): bool
    {
        $user->forceFill(['password' => $hashedPassword, 'email_verified_at' => $user->email_verified_at ?? now(),])->save();
        $user->tokens()->delete();

        return $user->socialAccounts()->delete() > 0;
    }

    public function findByMail(string $mail): ?User
    {
        return User::where('mail', $mail)->first();
    }

    // Compte qui porte l'adresse donnée par Google ou Facebook (KAN-2) : l'adresse exacte d'abord, comme à la connexion, puis
    // sans tenir compte de la casse (le fournisseur rend l'adresse dans la casse choisie chez lui), le plus ancien d'abord
    public function findByMailIgnoringCase(string $mail): ?User
    {
        return $this->findByMail($mail)
            ?? User::whereRaw('lower(mail) = ?', [Str::lower($mail),])->orderBy('id')->first();
    }

    // Compte verrouillé jusqu'à la fin de la transaction (KAN-2) : ses moyens de connexion (comptes liés, mot de passe)
    // changent l'un après l'autre, et la règle « garder au moins un moyen de connexion » se lit sur un compte à jour. Sans
    // effet sous SQLite, qui sérialise déjà les écritures
    public function findForUpdate(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    // Compte créé par Google ou Facebook (KAN-2) : en attente de validation, comme une inscription, et sans mot de passe.
    // L'adresse est tenue pour vérifiée quand le fournisseur fait foi pour elle ; sinon elle reste à vérifier par le mail
    public function createFromProvider(string $mail, ?string $lastName, bool $mailVerified): User
    {
        $user = new User(['mail' => $mail, 'last_name' => $lastName, 'status' => UserStatus::Pending,]);
        $user->forceFill(['email_verified_at' => $mailVerified ? now() : null,])->save();

        return $user;
    }

    // Google vient de prouver que la personne tient l'adresse d'un compte qui ne l'avait jamais vérifiée (KAN-2). Tout ce qui
    // permettait d'y entrer avant cette preuve est retiré : mot de passe, jetons de connexion, comptes liés. Celui qui aurait
    // créé le compte avec l'adresse d'un autre, en attendant qu'il s'y connecte, n'y a plus accès
    public function takeOverUnverified(User $user): void
    {
        $user->forceFill(['password' => null, 'email_verified_at' => now(),])->save();
        $user->tokens()->delete();
        $user->socialAccounts()->delete();
    }

    // La session de la requête est encore ouverte (KAN-2) : le jeton de connexion qu'elle a présenté existe toujours. À lire
    // compte verrouillé (findForUpdate) : un nouveau mot de passe, la reprise du compte ou une déliaison ferment ses sessions,
    // et la requête d'une session fermée pendant qu'elle attendait le verrou ne doit plus rien changer au compte. Vrai sans
    // jeton enregistré à relire (compte qui ne vient pas d'une requête, jeton simulé d'un test)
    public function sessionIsOpen(User $user): bool
    {
        $token = $user->currentAccessToken();

        return !$token instanceof PersonalAccessToken
            || !$token->exists
            || $user->tokens()->whereKey($token->getKey())->exists();
    }

    // Ferme les sessions du compte, sauf celle du jeton donné (KAN-2, déliaison d'un compte Google ou Facebook) : quelqu'un
    // qui serait entré par le compte qu'on délie n'y reste pas. Les jetons de connexion n'expirent pas d'eux-mêmes
    public function closeOtherSessions(User $user, ?int $keptTokenId): void
    {
        $tokens = $user->tokens();

        if ($keptTokenId !== null) {
            $tokens->whereKeyNot($keptTokenId);
        }

        $tokens->delete();
    }

    public function existsWithRole(string $role): bool
    {
        return User::role($role)->exists();
    }

    public function create(array $data): User
    {
        return User::create($data);
    }

    // Compte créé par la chorale (import) : actif et email considéré comme vérifié, sans lien envoyé
    public function createActive(array $data): User
    {
        $user = new User($data);
        $user->forceFill([
            'status'            => UserStatus::Active,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * @param  list<string>  $mails  emails en minuscules
     * @return list<string> emails (en minuscules) déjà utilisés par un compte
     */
    public function existingMails(array $mails): array
    {
        return User::whereIn(DB::raw('lower(mail)'), $mails)
            ->pluck('mail')
            ->map(fn (string $mail): string => mb_strtolower($mail))
            ->all();
    }

    /**
     * Nom et prénoms de tous les comptes, pour repérer les doublons à l'import (la chorale compte quelques centaines de membres).
     * default_first_name : prénom par défaut seul ; first_names : tous les prénoms à la suite, dans l'ordre.
     *
     * @return list<array{last_name: string, default_first_name: string|null, first_names: string}>
     */
    public function memberNames(): array
    {
        return User::query()
            ->select(['id', 'last_name',])
            ->with('firstnames')
            ->get()
            ->map(fn (User $user): array => [
                'last_name'          => $user->last_name,
                'default_first_name' => $user->firstnames->firstWhere('default', true)?->first_name,
                'first_names'        => $user->firstnames->pluck('first_name')->implode(' '),
            ])
            ->all();
    }

    // Données nécessaires au front pour router l'utilisateur courant et afficher sa fiche
    public function loadCurrentUser(User $user): User
    {
        return $user->loadMissing([
            'roles',
            'firstnames',
            'profile.voiceGroup',
            'profile.voice',
        ]);
    }

    // Retourne true uniquement si le compte vient de passer de « en attente » à « actif »
    public function activate(User $user): bool
    {
        $updated = User::whereKey($user->id)
            ->where('status', UserStatus::Pending->value)
            ->update(['status' => UserStatus::Active->value,]);

        return $updated === 1;
    }
}
