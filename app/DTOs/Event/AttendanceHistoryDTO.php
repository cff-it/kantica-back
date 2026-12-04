<?php

namespace App\DTOs\Event;

use App\Models\Event;
use Illuminate\Pagination\LengthAwarePaginator;

class AttendanceHistoryDTO
{
    /**
     * @param  LengthAwarePaginator<int, Event>  $events  une page de l'historique, avec `present` sur chaque événement
     * @param  int  $recentPresent  présences sur les derniers événements de l'historique (le « 8 » de « 8/10 »)
     * @param  int  $recentEvents  nombre de ces derniers événements (10 au plus : le « 10 »)
     * @param  string  $since  début du compte des présences (« 2023-01-01 »), comme les classements
     * @param  int  $presencesSince  présences aux répétitions depuis `$since` (« 149 répétitions depuis janvier 2023 », KAN-122)
     */
    public function __construct(
        public readonly LengthAwarePaginator $events,
        public readonly int $recentPresent,
        public readonly int $recentEvents,
        public readonly string $since,
        public readonly int $presencesSince,
    ) {}
}
