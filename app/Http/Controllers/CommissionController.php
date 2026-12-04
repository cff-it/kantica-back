<?php

namespace App\Http\Controllers;

use App\Actions\User\CreateCommissionAction;
use App\Actions\User\DeleteCommissionAction;
use App\Actions\User\ListCommissionsAction;
use App\Actions\User\SetCommissionMembersAction;
use App\Actions\User\SetCommissionRightsAction;
use App\Actions\User\UpdateCommissionAction;
use App\Http\Requests\User\CreateCommissionRequest;
use App\Http\Requests\User\DeleteCommissionRequest;
use App\Http\Requests\User\SetCommissionMembersRequest;
use App\Http\Requests\User\SetCommissionRightsRequest;
use App\Http\Requests\User\UpdateCommissionRequest;
use App\Http\Resources\CommissionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Commissions (KAN-114) : écran « Commissions et droits », réservé à l'admin (porte `manage-rights` sur les routes)
class CommissionController extends Controller
{
    public function index(ListCommissionsAction $action): AnonymousResourceCollection
    {
        return CommissionResource::collection($action());
    }

    public function store(CreateCommissionRequest $request, CreateCommissionAction $action): JsonResponse
    {
        return CommissionResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateCommissionRequest $request, int $commission, UpdateCommissionAction $action): CommissionResource
    {
        return CommissionResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteCommissionRequest $request, int $commission, DeleteCommissionAction $action): JsonResponse
    {
        $action($commission);

        return response()->json(null, 204);
    }

    public function setMembers(
        SetCommissionMembersRequest $request,
        int $commission,
        SetCommissionMembersAction $action,
    ): CommissionResource {
        return CommissionResource::make($action($request->toDTO()));
    }

    public function setRights(
        SetCommissionRightsRequest $request,
        int $commission,
        SetCommissionRightsAction $action,
    ): CommissionResource {
        return CommissionResource::make($action($request->toDTO()));
    }
}
