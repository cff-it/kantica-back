<?php

namespace App\Http\Controllers;

use App\Actions\Song\CreateSongCategoryAction;
use App\Actions\Song\DeleteSongCategoryAction;
use App\Actions\Song\ListSongCategoriesAction;
use App\Actions\Song\UpdateSongCategoryAction;
use App\Http\Requests\Song\CreateSongCategoryRequest;
use App\Http\Requests\Song\DeleteSongCategoryRequest;
use App\Http\Requests\Song\UpdateSongCategoryRequest;
use App\Http\Resources\SongCategoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Catégories de chants (KAN-95) : liste pour les trois rôles, ajout, modification et suppression par l'admin
class SongCategoryController extends Controller
{
    public function index(ListSongCategoriesAction $action): AnonymousResourceCollection
    {
        return SongCategoryResource::collection($action());
    }

    public function store(CreateSongCategoryRequest $request, CreateSongCategoryAction $action): JsonResponse
    {
        return SongCategoryResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(UpdateSongCategoryRequest $request, int $category, UpdateSongCategoryAction $action): SongCategoryResource
    {
        return SongCategoryResource::make($action($request->toDTO()));
    }

    public function destroy(DeleteSongCategoryRequest $request, int $category, DeleteSongCategoryAction $action): JsonResponse
    {
        $action($category);

        return response()->json(null, 204);
    }
}
