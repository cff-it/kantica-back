<?php

namespace App\Http\Controllers;

use App\Actions\Event\GetOwnAttendanceHistoryAction;
use App\Http\Requests\Event\ListOwnAttendanceHistoryRequest;
use App\Http\Resources\AttendanceHistoryItemResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Historique de présence du membre connecté (KAN-22) : aucun identifiant de membre dans l'adresse
class AttendanceHistoryController extends Controller
{
    public function index(ListOwnAttendanceHistoryRequest $request, GetOwnAttendanceHistoryAction $action): AnonymousResourceCollection
    {
        $history = $action($request->toDTO());

        // `meta` : la pagination, le résumé « 8/10 » et le total des répétitions depuis janvier 2023 (KAN-122)
        return AttendanceHistoryItemResource::collection($history->events)->additional([
            'meta' => [
                'summary'         => ['present' => $history->recentPresent, 'events' => $history->recentEvents,],
                'presences_since' => ['since' => $history->since, 'total' => $history->presencesSince,],
            ],
        ]);
    }
}
