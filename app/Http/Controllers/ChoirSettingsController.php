<?php

namespace App\Http\Controllers;

use App\Actions\Choir\ShowChoirSettingsAction;
use App\Actions\Choir\UpdateChoirSettingsAction;
use App\Http\Requests\Choir\UpdateChoirSettingsRequest;
use App\Http\Resources\ChoirSettingsResource;

// Réglages de la chorale (KAN-106) : lus par les trois rôles, réglés par l'admin et la secrétaire
class ChoirSettingsController extends Controller
{
    public function show(ShowChoirSettingsAction $action): ChoirSettingsResource
    {
        return ChoirSettingsResource::make($action());
    }

    public function update(UpdateChoirSettingsRequest $request, UpdateChoirSettingsAction $action): ChoirSettingsResource
    {
        return ChoirSettingsResource::make($action($request->changes()));
    }
}
