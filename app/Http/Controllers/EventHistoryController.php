<?php

namespace App\Http\Controllers;

use App\Actions\Event\ListEventHistoryAction;
use App\Http\Requests\Event\ListEventHistoryRequest;
use App\Http\Resources\EventHistoryEntryResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Historique des modifications d'un événement (KAN-123) : lecture seule, paginée
class EventHistoryController extends Controller
{
    public function index(ListEventHistoryRequest $request, ListEventHistoryAction $action): AnonymousResourceCollection
    {
        return EventHistoryEntryResource::collection($action($request->toDTO()));
    }
}
