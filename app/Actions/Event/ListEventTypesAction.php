<?php

namespace App\Actions\Event;

use App\Models\EventType;
use App\Repositories\EventTypeRepository;
use Illuminate\Database\Eloquent\Collection;

// Types d'événements (KAN-117), dans l'ordre de la liste, masqués compris : le formulaire d'un événement ne propose que les
// autres, la liste et le filtre les montrent tous
readonly class ListEventTypesAction
{
    public function __construct(private EventTypeRepository $types) {}

    /**
     * @return Collection<int, EventType>
     */
    public function __invoke(): Collection
    {
        return $this->types->all();
    }
}
