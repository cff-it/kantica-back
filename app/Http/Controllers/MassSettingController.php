<?php

namespace App\Http\Controllers;

use App\Actions\Song\CreateMassSettingAction;
use App\Actions\Song\DeleteMassSettingAction;
use App\Actions\Song\ListMassSettingsAction;
use App\Actions\Song\ShowMassSettingAction;
use App\Actions\Song\UpdateMassSettingAction;
use App\Http\Requests\Song\CreateMassSettingRequest;
use App\Http\Requests\Song\DeleteMassSettingRequest;
use App\Http\Requests\Song\UpdateMassSettingRequest;
use App\Http\Resources\MassSettingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Messes chantées (KAN-99) : lecture pour les trois rôles, ajout, modification et suppression par l'admin
class MassSettingController extends Controller
{
    public function index(ListMassSettingsAction $action): AnonymousResourceCollection
    {
        return MassSettingResource::collection($action());
    }

    public function show(int $massSetting, ShowMassSettingAction $action): MassSettingResource
    {
        return MassSettingResource::make($action($massSetting));
    }

    public function store(CreateMassSettingRequest $request, CreateMassSettingAction $action): JsonResponse
    {
        return MassSettingResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateMassSettingRequest $request, int $massSetting, UpdateMassSettingAction $action): MassSettingResource
    {
        return MassSettingResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteMassSettingRequest $request, int $massSetting, DeleteMassSettingAction $action): JsonResponse
    {
        $action($massSetting);

        return response()->json(null, 204);
    }
}
