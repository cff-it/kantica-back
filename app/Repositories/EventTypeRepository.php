<?php

namespace App\Repositories;

use App\DTOs\Event\EventTypeDTO;
use App\Enums\EventTypeCode;
use App\Models\EventType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

// Types d'événements (KAN-117) : une liste ordonnée, enregistrée en entier par « Réglages des événements »
class EventTypeRepository
{
    /**
     * @return Collection<int, EventType>
     */
    public function all(): Collection
    {
        return EventType::query()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Les types, verrouillés jusqu'à la fin de la transaction : deux enregistrements de la liste passent l'un après l'autre.
     *
     * @return Collection<int, EventType>
     */
    public function allForUpdate(): Collection
    {
        return EventType::query()->orderBy('position')->orderBy('id')->lockForUpdate()->get();
    }

    public function idForCode(EventTypeCode $code): ?int
    {
        return EventType::query()->where('code', $code->value)->value('id');
    }

    // Vrai si le type existe et n'est pas masqué : seul un type visible se propose pour un nouvel événement
    public function isSelectable(int $id): bool
    {
        return EventType::query()->whereKey($id)->where('hidden', false)->exists();
    }

    /**
     * Enregistre la liste complète, dans l'ordre reçu : un type sans `id` est ajouté, les autres sont mis à jour. Aucun n'est
     * supprimé (l'Action refuse une liste incomplète). La couleur est rangée en minuscules.
     *
     * @param  Collection<int, EventType>  $current  types verrouillés par `allForUpdate`
     * @param  list<EventTypeDTO>  $types
     */
    public function sync(Collection $current, array $types): void
    {
        $byId = $current->keyBy('id');

        foreach ($types as $index => $type) {
            $attributes = [
                'name'     => $type->name,
                'color'    => Str::lower($type->color),
                'hidden'   => $type->hidden,
                'position' => $index + 1,
            ];

            if ($type->id === null) {
                EventType::create($attributes);
            } else {
                $byId[$type->id]->fill($attributes)->save();
            }
        }
    }
}
