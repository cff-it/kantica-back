<?php

namespace App\Http\Controllers;

use App\Actions\Document\DeleteDocumentCategoryAction;
use App\Actions\Document\ListDocumentCategoriesAction;
use App\Actions\Document\SaveDocumentCategoryAction;
use App\Http\Requests\Document\SaveDocumentCategoryRequest;
use App\Http\Resources\DocumentCategoryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Catégories de documents : liste pour tout membre ; ajout, renommage et suppression avec le droit « gérer la documentation »
class DocumentCategoryController extends Controller
{
    public function index(ListDocumentCategoriesAction $action): AnonymousResourceCollection
    {
        return DocumentCategoryResource::collection($action());
    }

    public function store(SaveDocumentCategoryRequest $request, SaveDocumentCategoryAction $action): JsonResponse
    {
        return DocumentCategoryResource::make($action($request->toDTO()))->response()->setStatusCode(201);
    }

    public function update(
        SaveDocumentCategoryRequest $request,
        int $category,
        SaveDocumentCategoryAction $action,
    ): DocumentCategoryResource {
        return DocumentCategoryResource::make($action($request->toDTO()));
    }

    public function destroy(int $category, DeleteDocumentCategoryAction $action): JsonResponse
    {
        $action($category);

        return response()->json(null, 204);
    }
}
