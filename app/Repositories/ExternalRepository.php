<?php

namespace App\Repositories;

use App\DTOs\Member\ExternalDTO;
use App\Models\External;
use App\Support\ExternalSortKey;
use Illuminate\Database\Eloquent\Collection;

/**
 * Externes de la chorale (KAN-115) : famille d'un membre, invités, musiciens, sans compte.
 */
class ExternalRepository
{
    // Ce que renvoie un externe : son membre de rattachement, avec ses prénoms (nom affiché)
    private const array DETAILS = ['member.firstnames',];

    /**
     * Tous les externes, triés par nom puis prénom sans tenir compte de la casse ni des accents, avec leur membre de
     * rattachement : trois requêtes, quel que soit leur nombre. La liste les filtre et les pagine en PHP, comme les membres
     * (quelques dizaines).
     *
     * @return Collection<int, External>
     */
    public function all(): Collection
    {
        return External::query()
            ->with(self::DETAILS)
            ->get()
            ->sortBy(fn (External $external) => ExternalSortKey::of($external))
            ->values();
    }

    public function findById(int $id): External
    {
        return External::findOrFail($id);
    }

    /**
     * Les externes de `$ids`, par nom puis prénom (saisie des présences, KAN-121).
     *
     * @param  list<int>  $ids
     * @return Collection<int, External>
     */
    public function findMany(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection();
        }

        return External::query()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (External $external) => ExternalSortKey::of($external))
            ->values();
    }

    /**
     * Identifiants de `$ids` qui désignent un externe, verrouillés en partage jusqu'à la fin de la transaction (invités d'une
     * inscription, KAN-119) : la suppression simultanée d'un externe passe avant (absent ici) ou après l'écriture.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function lockExistingForShare(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return External::query()->whereIn('id', $ids)->sharedLock()->pluck('id')->map(intval(...))->all();
    }

    // À appeler dans une transaction : une modification et une suppression simultanées passent l'une après l'autre
    public function findByIdForUpdate(int $id): External
    {
        return External::lockForUpdate()->findOrFail($id);
    }

    public function create(ExternalDTO $dto): External
    {
        return $this->withDetails(External::create($this->attributes($dto)));
    }

    // Toute la fiche de l'externe est remplacée : un champ facultatif absent est effacé
    public function update(External $external, ExternalDTO $dto): External
    {
        $external->update($this->attributes($dto));

        return $this->withDetails($external);
    }

    public function delete(External $external): void
    {
        $external->delete();
    }

    private function withDetails(External $external): External
    {
        return $external->load(self::DETAILS);
    }

    /**
     * @return array{last_name: string, first_name: ?string, type: string, member_id: ?int, phone: ?string}
     */
    private function attributes(ExternalDTO $dto): array
    {
        return [
            'last_name'  => $dto->lastName,
            'first_name' => $dto->firstName,
            'type'       => $dto->type->value,
            'member_id'  => $dto->memberId,
            'phone'      => $dto->phone,
        ];
    }
}
