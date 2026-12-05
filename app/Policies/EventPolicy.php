<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Event;
use App\Models\User;
use App\Services\UserRightsService;

// Événements : lecture pour tout membre (un des trois rôles, comme le répertoire : KAN-118) ; le reste suit les droits
// (KAN-114). Les routes appellent la Policy avec la classe, sans événement : le refus 403 passe avant tout 404
class EventPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Liste, fiche, types et lieux (KAN-118) : avant, `GET /api/events` ne contrôlait rien
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    public function view(User $user, ?Event $event = null): bool
    {
        return $this->viewAny($user);
    }

    // Création d'un événement (KAN-12, formulaire « Nouvel événement ») : droit « gérer les événements » (KAN-114 ; avant,
    // le bureau et l'admin)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // Modification, annulation et suppression (KAN-117) : même droit. Le responsable d'un événement ne le modifie qu'avec ce
    // droit (décision du cadrage du lot 8)
    public function update(User $user, ?Event $event = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    public function delete(User $user, ?Event $event = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // « Réglages des événements » (KAN-117) : types d'événements et lieux, avec le droit « gérer les événements »
    public function manageSettings(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // « S'inscrire », « Modifier mon inscription » et « Annuler mon inscription » (KAN-119) : tout membre, pour lui-même
    public function subscribe(User $user): bool
    {
        return $this->viewAny($user);
    }

    // Liste nominative des inscrits (KAN-119) : le responsable de l'événement, et le droit « gérer les événements »
    // (décision du cadrage du lot 8). Appelée avec l'événement par la requête, après le contrôle de la route
    public function viewSubscriptions(User $user, ?Event $event = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents)
            || ($event?->manager_id !== null && $event->manager_id === $user->id);
    }

    // Historique des modifications (KAN-123, décision Q28) : comme la liste des inscrits, le responsable de l'événement et le
    // droit « gérer les événements ». Ses lignes des paiements demandent en plus « suivre les cotisations » (`trackDues`)
    public function viewHistory(User $user, ?Event $event = null): bool
    {
        return $this->viewSubscriptions($user, $event);
    }

    // Saisie des présences (KAN-12, US-11) : droit « saisir les présences » (KAN-114 ; avant, le bureau et l'admin)
    public function manageAttendances(User $user): bool
    {
        return $this->rights->has($user, PermissionName::RecordAttendances);
    }

    // Cotisations d'un événement (KAN-120 : tableau, enregistrement et annulation des paiements, `/api/events/{event}/dues`) :
    // droit « suivre les cotisations » (KAN-114)
    public function trackDues(User $user): bool
    {
        return $this->rights->has($user, PermissionName::TrackDues);
    }
}
