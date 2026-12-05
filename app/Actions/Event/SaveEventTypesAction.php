<?php

namespace App\Actions\Event;

use App\DTOs\Event\EventTypeDTO;
use App\Enums\EventTypeCode;
use App\Models\EventType;
use App\Repositories\EventTypeRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Types d'événements (KAN-117, « Réglages des événements ») : la liste complète, enregistrée d'un coup sous verrou (deux
 * enregistrements simultanés passent l'un après l'autre). Refusée (422) si un type existant manque (un type ne se supprime
 * pas : il se masque) ou si la répétition est masquée (le classement de présence ne compte qu'elle, KAN-122).
 */
readonly class SaveEventTypesAction
{
    public function __construct(private EventTypeRepository $types) {}

    /**
     * @param  list<EventTypeDTO>  $types
     * @return Collection<int, EventType>
     */
    public function __invoke(array $types): Collection
    {
        DB::transaction(function () use ($types) {
            $current = $this->types->allForUpdate();
            $sentIds = array_filter(array_map(fn (EventTypeDTO $type) => $type->id, $types));

            if (array_diff($current->modelKeys(), $sentIds) !== []) {
                throw ValidationException::withMessages([
                    'types' => ['Un type d\'événement ne se supprime pas : masquez-le.',],
                ]);
            }

            $repetitionId = $current->first(fn (EventType $type) => $type->code === EventTypeCode::Repetition)?->id;

            foreach ($types as $index => $type) {
                if ($type->hidden && $type->id !== null && $type->id === $repetitionId) {
                    throw ValidationException::withMessages([
                        "types.{$index}.hidden" => ['La répétition ne se masque pas : le classement de présence la compte.',],
                    ]);
                }
            }

            $this->types->sync($current, $types);
        });

        return $this->types->all();
    }
}
