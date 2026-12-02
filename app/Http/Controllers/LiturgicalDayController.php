<?php

namespace App\Http\Controllers;

use App\Actions\Liturgy\ShowLiturgicalDayAction;
use App\Http\Requests\Liturgy\ShowLiturgicalDayRequest;
use App\Http\Resources\LiturgicalDayResource;

// Jour liturgique d'une date selon l'AELF (KAN-109) : le nom que « Nouvelle messe » propose
class LiturgicalDayController extends Controller
{
    public function show(ShowLiturgicalDayRequest $request, ShowLiturgicalDayAction $action): LiturgicalDayResource
    {
        return LiturgicalDayResource::make($action($request->day(), $request->isSundayMass()));
    }
}
