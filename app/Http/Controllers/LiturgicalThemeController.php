<?php

namespace App\Http\Controllers;

use App\Actions\Song\CreateLiturgicalThemeAction;
use App\Actions\Song\ListLiturgicalThemesAction;
use App\Actions\Song\UpdateLiturgicalThemeAction;
use App\Http\Requests\Song\CreateLiturgicalThemeRequest;
use App\Http\Requests\Song\UpdateLiturgicalThemeRequest;
use App\Http\Resources\LiturgicalThemeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Thèmes liturgiques (KAN-23) : liste pour tous les rôles, ajout et modification par l'admin
class LiturgicalThemeController extends Controller
{
    public function index(ListLiturgicalThemesAction $action): AnonymousResourceCollection
    {
        return LiturgicalThemeResource::collection($action());
    }

    public function store(CreateLiturgicalThemeRequest $request, CreateLiturgicalThemeAction $action): JsonResponse
    {
        return LiturgicalThemeResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateLiturgicalThemeRequest $request, int $theme, UpdateLiturgicalThemeAction $action): LiturgicalThemeResource
    {
        return LiturgicalThemeResource::make($action($request->toDTO()));
    }
}
