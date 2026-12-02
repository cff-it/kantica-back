<?php

namespace App\Http\Controllers;

use App\Actions\Song\CreateLibrettoAction;
use App\Actions\Song\DeleteLibrettoAction;
use App\Actions\Song\ListLibrettiAction;
use App\Actions\Song\UpdateLibrettoAction;
use App\Http\Requests\Song\CreateLibrettoRequest;
use App\Http\Requests\Song\DeleteLibrettoRequest;
use App\Http\Requests\Song\UpdateLibrettoRequest;
use App\Http\Resources\LibrettoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Livrets (KAN-96) : liste pour les trois rôles, ajout, modification et suppression par l'admin
class LibrettoController extends Controller
{
    public function index(ListLibrettiAction $action): AnonymousResourceCollection
    {
        return LibrettoResource::collection($action());
    }

    public function store(CreateLibrettoRequest $request, CreateLibrettoAction $action): JsonResponse
    {
        return LibrettoResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateLibrettoRequest $request, int $libretto, UpdateLibrettoAction $action): LibrettoResource
    {
        return LibrettoResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteLibrettoRequest $request, int $libretto, DeleteLibrettoAction $action): JsonResponse
    {
        $action($libretto);

        return response()->json(null, 204);
    }
}
