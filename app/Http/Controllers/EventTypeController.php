<?php

namespace App\Http\Controllers;

use App\Actions\Event\ListEventTypesAction;
use App\Actions\Event\SaveEventTypesAction;
use App\Http\Requests\Event\SaveEventTypesRequest;
use App\Http\Resources\EventTypeResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Types d'événements (KAN-117) : lecture pour tout membre, liste enregistrée en entier avec le droit « gérer les événements »
// (EventPolicy, sur les routes)
class EventTypeController extends Controller
{
    public function index(ListEventTypesAction $action): AnonymousResourceCollection
    {
        return EventTypeResource::collection($action());
    }

    public function update(SaveEventTypesRequest $request, SaveEventTypesAction $action): AnonymousResourceCollection
    {
        return EventTypeResource::collection($action($request->toDTOs()));
    }
}
