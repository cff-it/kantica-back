<?php

namespace App\Http\Controllers;

use App\Actions\Mass\CreateMassSlideAction;
use App\Actions\Mass\DeleteMassSlideAction;
use App\Actions\Mass\KeepMassSlideAction;
use App\Actions\Mass\MoveMassSlideAction;
use App\Actions\Mass\RefreshMassSlideAction;
use App\Actions\Mass\ResetMassSlidesAction;
use App\Actions\Mass\RestoreMassSlideAction;
use App\Actions\Mass\ShowMassSlidesAction;
use App\Actions\Mass\UpdateMassSlideAction;
use App\Http\Requests\Mass\CreateMassSlideRequest;
use App\Http\Requests\Mass\PlaceMassSlideRequest;
use App\Http\Requests\Mass\UpdateMassSlideRequest;
use App\Http\Resources\MassSlideResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Diapositives enregistrées d'une messe (KAN-124) : chaque réponse est la liste des diapositives, dans l'ordre du diaporama.
// `$mass` est l'identifiant de la messe (traduit de son UUID, `Route::bind`), `$slide` l'UUID de la diapositive
class MassSlideController extends Controller
{
    public function index(int $mass, ShowMassSlidesAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($mass)->states);
    }

    // Diapositive ajoutée (KAN-126) : 201, l'UUID de la nouvelle dans `meta.slide`
    public function store(CreateMassSlideRequest $request, CreateMassSlideAction $action): JsonResponse
    {
        $created = $action($request->toDTO());

        return MassSlideResource::collection($created->sync->states)
            ->additional(['meta' => ['slide' => $created->slideUuid,],])
            ->response()
            ->setStatusCode(201);
    }

    // Diapositive déplacée, ou remise de la corbeille (KAN-126)
    public function move(PlaceMassSlideRequest $request, MoveMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($request->toDTO())->states);
    }

    public function restore(PlaceMassSlideRequest $request, RestoreMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($request->toDTO())->states);
    }

    public function reset(int $mass, ResetMassSlidesAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($mass)->states);
    }

    // Contenu enregistré depuis l'éditeur (KAN-125)
    public function update(UpdateMassSlideRequest $request, UpdateMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($request->toDTO())->states);
    }

    public function refresh(int $mass, string $slide, RefreshMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($mass, $slide)->states);
    }

    public function keep(int $mass, string $slide, KeepMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($mass, $slide)->states);
    }

    public function destroy(int $mass, string $slide, DeleteMassSlideAction $action): AnonymousResourceCollection
    {
        return MassSlideResource::collection($action($mass, $slide)->states);
    }
}
