<?php

namespace App\Repositories;

use App\Enums\MassPeriod;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassPartType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class MassRepository
{
    /**
     * Liste des messes (KAN-21) : « À venir » à partir de `$today` compris, de la plus proche à la plus lointaine ;
     * « Passées » de la plus récente à la plus ancienne. Chaque messe compte ses parties, et celles qui ont un cantique
     * (colonne « Chants » du web : « 5 / 7 parties »). `$today` est la date du jour de la chorale (« 2026-11-30 »)
     */
    public function paginateForPeriod(MassPeriod $period, string $today, int $page, int $perPage): LengthAwarePaginator
    {
        $query = Mass::query()->withCount([
            'parts',
            'parts as ready_parts_count' => fn (Builder $parts) => $parts->has('massSongs'),
        ]);

        // Comparaison directe, qui laisse un index sur `date` utilisable (revue de la PR). Sous SQLite, la date est rangée avec
        // une heure (« 2026-11-29 00:00:00 ») : la comparaison de textes avec « 2026-11-29 » donne le même résultat
        if ($period === MassPeriod::Upcoming) {
            $query->where('date', '>=', $today)->orderBy('date')->orderBy('id');
        } else {
            $query->where('date', '<', $today)->orderByDesc('date')->orderByDesc('id');
        }

        return $query->paginate($perPage, ['*'], 'page', $page)->withQueryString();
    }

    public function findById(int $id): Mass
    {
        return Mass::findOrFail($id);
    }

    // Nouvelle messe (KAN-21) : avec ses parties dans l'ordre et leur type
    public function findWithParts(int $id): Mass
    {
        return Mass::with(['parts.type',])->findOrFail($id);
    }

    // Messe composée : parties, cantiques et rôles
    public function findWithComposition(int $id): Mass
    {
        return Mass::with(['parts.type', 'parts.massSongs.song', 'roleAssignments.user', 'roleAssignments.massRole'])
            ->findOrFail($id);
    }

    public function create(array $data): Mass
    {
        return Mass::create($data);
    }

    // Parties d'une nouvelle messe (KAN-21) : une par type, vides, dans l'ordre liturgique des types (`position`)
    public function createParts(Mass $mass): void
    {
        MassPartType::query()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->each(fn (MassPartType $type) => $mass->parts()->create(['mass_part_type_id' => $type->id,]));
    }

    public function update(Mass $mass, array $data): void
    {
        $mass->update($data);
    }

    // Les parties, leurs cantiques, les ordres de sections et les rôles de la messe partent avec elle (cascades de la base)
    public function delete(Mass $mass): void
    {
        $mass->delete();
    }

    public function findPartById(int $partId): MassPart
    {
        return MassPart::findOrFail($partId);
    }
}
