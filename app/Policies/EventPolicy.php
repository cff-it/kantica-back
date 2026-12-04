<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Event;
use App\Models\User;
use App\Services\UserRightsService;

// Événements : lecture pour tout compte validé ; le reste suit les droits (KAN-114). Les routes appellent la Policy avec la
// classe, sans événement : le refus 403 passe avant tout 404
class EventPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Event $event): bool
    {
        return true;
    }

    // Création d'un événement (KAN-12, formulaire « Nouvel événement ») : droit « gérer les événements » (KAN-114 ; avant,
    // le bureau et l'admin)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // Modification et suppression : aucune route encore (lot 8), même droit. Le rôle « responsable », cité ici auparavant,
    // n'a jamais existé
    public function update(User $user, ?Event $event = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    public function delete(User $user, ?Event $event = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // Inscription d'un membre à un événement (`POST /api/events/{event}/subscribe`) : droit « gérer les événements » jusqu'au
    // lot 8 (décision du cadrage du lot 7) ; avant KAN-114, la route ne contrôlait rien
    public function manageRegistrations(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageEvents);
    }

    // Saisie des présences (KAN-12, US-11) et pointage d'un membre (`POST /api/events/{event}/check-in`, sans contrôle avant
    // KAN-114) : droit « saisir les présences » (avant, le bureau et l'admin)
    public function manageAttendances(User $user): bool
    {
        return $this->rights->has($user, PermissionName::RecordAttendances);
    }

    // Cotisations d'un événement (`/api/events/{event}/payments`, sans contrôle avant KAN-114) : droit « suivre les
    // cotisations »
    public function trackDues(User $user): bool
    {
        return $this->rights->has($user, PermissionName::TrackDues);
    }
}
