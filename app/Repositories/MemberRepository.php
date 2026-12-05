<?php

namespace App\Repositories;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\MemberSortKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MemberRepository
{
    // Tous les membres recensés pour la liste du bureau (US-08), comptes en attente compris.
    public function allRegistered(): Collection
    {
        return $this->registered()
            ->with(['firstnames', 'profile.voiceGroup', 'profile.voice',])
            ->get();
    }

    // Membres dont la présence se saisit (US-11), triés par nom puis prénom : la liste de la saisie des présences
    public function allAttendees(): Collection
    {
        return $this->attendees()
            ->with(['firstnames', 'profile.voiceGroup', 'profile.voice',])
            ->get()
            ->sortBy(fn (User $member) => MemberSortKey::of($member))
            ->values();
    }

    /**
     * Identifiants des membres dont la présence peut être saisie.
     *
     * @return list<int>
     */
    public function attendeeIds(): array
    {
        return $this->attendees()->pluck('id')->all();
    }

    // Les mêmes identifiants en sous-requête : l'aperçu des événements ne compte que les présences de la liste de saisie
    public function attendeeIdsQuery(): Builder
    {
        return $this->attendees()->select('id');
    }

    // Vrai si le compte est dans la liste de saisie des présences, qu'il garde verrouillé en partage jusqu'à la fin de la
    // transaction : rattacher un externe à un membre (KAN-115) n'attend que les écritures sur ce compte, et la suppression du
    // compte attend que l'externe soit écrit
    public function lockAttendeeForShare(int $id): bool
    {
        return $this->attendees()->whereKey($id)->sharedLock()->value('id') !== null;
    }

    // Effectif de la liste de saisie (« 8 / 9 présents »)
    public function countAttendees(): int
    {
        return $this->attendees()->count();
    }

    /**
     * Membres donnés, avec leurs prénoms, en une requête (lignes d'un classement, KAN-3).
     *
     * @param  list<int>  $ids
     */
    public function findWithFirstnames(array $ids): Collection
    {
        return User::query()->whereIn('id', $ids)->with('firstnames')->get();
    }

    // Compte d'un choriste : actif ou en attente, et pas le compte administrateur originel, comme la liste de saisie des
    // présences. `choir_member` de `GET /api/me` (KAN-117 : seul un choriste devient responsable de ce qu'il crée)
    public function isAttendee(int $userId): bool
    {
        return $this->attendees()->whereKey($userId)->exists();
    }

    // Membres actifs et comptes en attente (la maquette de la saisie en montre un : réponse du ticket KAN-12)
    private function attendees(): Builder
    {
        return $this->registered()->whereIn('status', [UserStatus::Active->value, UserStatus::Pending->value,]);
    }

    // Seul le compte administrateur originel (compte technique, identifié par SUPER_ADMIN_MAIL) n'est pas un choriste. Un
    // compte sans email (membre ajouté sans adresse par le bureau) en est un : `!=` n'est jamais vrai face à NULL, d'où le
    // `whereNull`
    private function registered(): Builder
    {
        $superAdminMail = config('kantica.super_admin.mail');

        return User::query()->when(
            filled($superAdminMail),
            fn (Builder $query) => $query->where(
                fn (Builder $mails) => $mails->whereNull('mail')->orWhere('mail', '!=', $superAdminMail),
            ),
        );
    }
}
