<?php

namespace App\Repositories;

use App\Enums\EventHistoryType;
use App\Models\EventHistoryEntry;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Historique des modifications d'un événement (KAN-123, lot 8) : ajout d'une ligne (jamais de modification ni de
 * suppression, sinon avec l'événement), lecture paginée.
 */
class EventHistoryRepository
{
    /**
     * @param  list<array{label: string, old: string|null, new: string}>  $lines
     */
    public function create(
        int $eventId,
        EventHistoryType $type,
        ?int $authorId,
        string $authorName,
        ?string $subjectName,
        array $lines,
        Carbon $at,
    ): EventHistoryEntry {
        return EventHistoryEntry::create([
            'event_id'     => $eventId,
            'type'         => $type,
            'author_id'    => $authorId,
            'author_name'  => $authorName,
            'subject_name' => $subjectName,
            'lines'        => $lines,
            'created_at'   => $at,
        ]);
    }

    /**
     * Lignes de l'événement, de la plus récente à la plus ancienne (ordre d'écriture dans une même seconde). Sans
     * `$withPayments`, celles des paiements sont écartées (droit « suivre les cotisations »).
     */
    public function paginateForEvent(int $eventId, bool $withPayments, int $page, int $perPage): LengthAwarePaginator
    {
        return EventHistoryEntry::query()
            ->where('event_id', $eventId)
            ->when(!$withPayments, fn ($entries) => $entries->whereNotIn(
                'type',
                array_map(fn (EventHistoryType $type) => $type->value, EventHistoryType::payments()),
            ))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*',], 'page', $page);
    }
}
