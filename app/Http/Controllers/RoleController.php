<?php

namespace App\Http\Controllers;

use App\Actions\User\ListRoleRightsAction;
use App\Actions\User\SetRoleRightsAction;
use App\Http\Requests\User\SetRoleRightsRequest;
use App\Http\Resources\RoleRightsResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Droits des rôles (KAN-114) : lignes Admin, Bureau et Membre du tableau des droits, réservé à l'admin (porte `manage-rights`)
class RoleController extends Controller
{
    public function index(ListRoleRightsAction $action): AnonymousResourceCollection
    {
        return RoleRightsResource::collection($action());
    }

    public function setRights(SetRoleRightsRequest $request, string $role, SetRoleRightsAction $action): RoleRightsResource
    {
        return RoleRightsResource::make($action($request->toDTO()));
    }
}
