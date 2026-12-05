<?php

namespace App\Repositories;

use App\Models\Event;
use App\Models\Place;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Lieux des événements (KAN-117) : nom unique, adresse et coordonnées GPS facultatives
class PlaceRepository
{
    private const string NAME_UNIQUE_INDEX = 'places_name_unique';

    /**
     * Les lieux par nom (sans casse ni accents), chacun avec le nombre d'événements qui s'y tiennent.
     *
     * @return Collection<int, Place>
     */
    public function all(): Collection
    {
        return Place::query()
            ->withCount('events')
            ->get()
            ->sortBy(fn (Place $place) => $this->comparisonKey($place->name))
            ->values();
    }

    public function find(int $id): Place
    {
        return Place::query()->withCount('events')->findOrFail($id);
    }

    // Le lieu verrouillé jusqu'à la fin de la transaction : un événement ne peut pas s'y rattacher pendant sa suppression
    public function findForUpdate(int $id): Place
    {
        return Place::query()->lockForUpdate()->findOrFail($id);
    }

    // Lieu choisi pour un événement (KAN-117), verrouillé en partage jusqu'à la fin de la transaction : une suppression
    // simultanée du lieu (verrou exclusif de DeletePlaceAction) passe avant ou après l'écriture de l'événement. Supprimé
    // entre la validation et ce verrou : 422, plutôt qu'une erreur 500 sur la clé étrangère
    public function lockForEvent(?int $placeId): void
    {
        if ($placeId !== null && Place::query()->whereKey($placeId)->sharedLock()->value('id') === null) {
            throw ValidationException::withMessages([
                'place_id' => ['Ce lieu vient d\'être supprimé : choisissez-en un autre.',],
            ]);
        }
    }

    /**
     * @param  array{name: string, address: string|null, latitude: float|null, longitude: float|null}  $attributes
     */
    public function create(array $attributes): Place
    {
        return Place::create($attributes)->loadCount('events');
    }

    /**
     * @param  array{name: string, address: string|null, latitude: float|null, longitude: float|null}  $attributes
     */
    public function update(Place $place, array $attributes): Place
    {
        $place->fill($attributes)->save();

        return $place->loadCount('events');
    }

    public function delete(Place $place): void
    {
        $place->delete();
    }

    public function isUsed(int $id): bool
    {
        return Event::query()->where('place_id', $id)->exists();
    }

    // « cathedrale d'andohalo » est pris si « Cathédrale d'Andohalo » existe : la règle `unique` serait sensible à la casse
    // et aux accents
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return Place::query()
            ->when($exceptId !== null, fn ($places) => $places->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index du nom ? Son nom sous PostgreSQL, sa colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'places.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
}
