<?php

namespace App\Http\Requests\Event;

use App\Models\Event;
use App\Repositories\EventRepository;

/**
 * « Modifier l'événement » (KAN-117) : l'événement complet (les champs d'EventRequest). Un champ facultatif absent ou vide
 * est effacé, responsable compris. Le type que l'événement porte reste accepté même masqué depuis.
 */
class UpdateEventRequest extends EventRequest
{
    private ?Event $event = null;

    // L'événement est lu ici (404 s'il n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(EventRepository $events): bool
    {
        $this->event = $events->findWithoutRelations((int) $this->route('event'));

        return $this->user()?->can('update', $this->event) ?? false;
    }

    protected function currentTypeId(): ?int
    {
        return $this->event?->event_type_id;
    }

    protected function currentManagerId(): ?int
    {
        return $this->event?->manager_id;
    }

    protected function managerId(): ?int
    {
        $managerId = $this->validated('manager_id');

        return $managerId === null ? null : (int) $managerId;
    }
}
