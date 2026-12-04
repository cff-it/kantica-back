<?php

namespace App\Actions\Event;

use App\Models\Place;
use App\Repositories\PlaceRepository;
use Illuminate\Database\Eloquent\Collection;

// Lieux des événements (KAN-117), par nom sans casse ni accents, chacun avec le nombre d'événements qui s'y tiennent
readonly class ListPlacesAction
{
    public function __construct(private PlaceRepository $places) {}

    /**
     * @return Collection<int, Place>
     */
    public function __invoke(): Collection
    {
        return $this->places->all();
    }
}
