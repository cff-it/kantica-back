<?php

namespace App\Http\Requests\Event;

use App\Models\Event;

/**
 * « Nouvel événement » (KAN-12, KAN-117) : les champs d'EventRequest. Sans `manager_id` dans la requête, le responsable est
 * le créateur, s'il est dans la liste des membres (le compte administrateur originel n'y est pas) ; `manager_id: null`
 * crée un événement sans responsable.
 */
class CreateEventRequest extends EventRequest
{
    // Défense en profondeur : la route contrôle déjà le droit « gérer les événements » avec la Policy
    public function authorize(): bool
    {
        return $this->user()?->can('create', Event::class) ?? false;
    }

    protected function currentTypeId(): ?int
    {
        return null;
    }

    protected function currentManagerId(): ?int
    {
        return null;
    }

    protected function managerId(): ?int
    {
        if ($this->has('manager_id')) {
            $managerId = $this->validated('manager_id');

            return $managerId === null ? null : (int) $managerId;
        }

        $creatorId = (int) $this->user()->id;

        return $this->isMember($creatorId) ? $creatorId : null;
    }
}
