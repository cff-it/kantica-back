<?php

namespace App\Http\Controllers;

use App\Actions\Member\CreateExternalAction;
use App\Actions\Member\DeleteExternalAction;
use App\Actions\Member\ListExternalsAction;
use App\Actions\Member\UpdateExternalAction;
use App\Http\Requests\Member\CreateExternalRequest;
use App\Http\Requests\Member\DeleteExternalRequest;
use App\Http\Requests\Member\ListExternalsRequest;
use App\Http\Requests\Member\UpdateExternalRequest;
use App\Http\Resources\ExternalResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Externes de la chorale (KAN-115) : famille d'un membre, invités, musiciens, gérés avec le droit « gérer les membres »
class ExternalController extends Controller
{
    public function index(ListExternalsRequest $request, ListExternalsAction $action): AnonymousResourceCollection
    {
        $list = $action($request->toDTO());

        // `meta.total` (pagination) suit la recherche et le filtre ; `externals_count` et `type_counts` non
        return ExternalResource::collection($list->externals)->additional([
            'meta' => [
                'externals_count' => $list->externalsCount,
                'type_counts'     => $list->typeCounts,
            ],
        ]);
    }

    public function store(CreateExternalRequest $request, CreateExternalAction $action): JsonResponse
    {
        return ExternalResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateExternalRequest $request, int $external, UpdateExternalAction $action): ExternalResource
    {
        return ExternalResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteExternalRequest $request, int $external, DeleteExternalAction $action): JsonResponse
    {
        $action($external, (int) $request->user()->id);

        return response()->json(null, 204);
    }
}
