<?php

namespace App\Http\Controllers;

use App\Actions\Member\CreateVoiceTypeAction;
use App\Actions\Member\DeleteVoiceTypeAction;
use App\Actions\Member\ListVoiceTypesAction;
use App\Actions\Member\UpdateVoiceTypeAction;
use App\Http\Requests\Member\CreateVoiceTypeRequest;
use App\Http\Requests\Member\DeleteVoiceTypeRequest;
use App\Http\Requests\Member\UpdateVoiceTypeRequest;
use App\Http\Resources\VoiceGroupTypesResource;
use App\Http\Resources\VoiceTypeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Types de voix de chaque pupitre (KAN-116) : lecture avec le droit « gérer les membres », écriture par l'admin (VoicePolicy,
// sur les routes)
class VoiceTypeController extends Controller
{
    public function index(ListVoiceTypesAction $action): AnonymousResourceCollection
    {
        return VoiceGroupTypesResource::collection($action());
    }

    public function store(CreateVoiceTypeRequest $request, CreateVoiceTypeAction $action): JsonResponse
    {
        return VoiceTypeResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateVoiceTypeRequest $request, int $voiceType, UpdateVoiceTypeAction $action): VoiceTypeResource
    {
        return VoiceTypeResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteVoiceTypeRequest $request, int $voiceType, DeleteVoiceTypeAction $action): JsonResponse
    {
        $action($voiceType);

        return response()->json(null, 204);
    }
}
