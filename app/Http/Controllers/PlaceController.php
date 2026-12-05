<?php

namespace App\Http\Controllers;

use App\Actions\Event\DeletePlaceAction;
use App\Actions\Event\ListPlacesAction;
use App\Actions\Event\SavePlaceAction;
use App\Http\Requests\Event\SavePlaceRequest;
use App\Http\Resources\PlaceResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Lieux des événements (KAN-117) : lecture pour tout membre, écriture avec le droit « gérer les événements » (EventPolicy,
// sur les routes)
class PlaceController extends Controller
{
    public function index(ListPlacesAction $action): AnonymousResourceCollection
    {
        return PlaceResource::collection($action());
    }

    public function store(SavePlaceRequest $request, SavePlaceAction $action): JsonResponse
    {
        return PlaceResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(SavePlaceRequest $request, int $place, SavePlaceAction $action): PlaceResource
    {
        return PlaceResource::make($action($request->toDTO()));
    }

    public function destroy(int $place, DeletePlaceAction $action): JsonResponse
    {
        $action($place);

        return response()->json(null, 204);
    }
}
