<?php

namespace App\Http\Controllers;

use App\Actions\User\ShowPreferencesAction;
use App\Actions\User\UpdatePreferencesAction;
use App\Http\Requests\User\UpdatePreferencesRequest;
use App\Http\Resources\UserPreferencesResource;
use Illuminate\Http\Request;

// Préférences du compte connecté (KAN-103) : lecture et modification, chacun les siennes
class PreferencesController extends Controller
{
    public function show(Request $request, ShowPreferencesAction $action): UserPreferencesResource
    {
        return UserPreferencesResource::make($action($request->user()));
    }

    public function update(UpdatePreferencesRequest $request, UpdatePreferencesAction $action): UserPreferencesResource
    {
        return UserPreferencesResource::make($action($request->user(), $request->changes()));
    }
}
