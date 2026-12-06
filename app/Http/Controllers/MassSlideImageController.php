<?php

namespace App\Http\Controllers;

use App\Actions\Mass\OpenMassSlideImageAction;
use App\Actions\Mass\StoreMassSlideImageAction;
use App\Http\Requests\Mass\StoreMassSlideImageRequest;
use App\Http\Resources\MassSlideImageResource;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Images des diapositives d'une messe (KAN-127). `$mass` est l'identifiant de la messe (traduit de son UUID, `Route::bind`),
// `$image` l'UUID de l'image
class MassSlideImageController extends Controller
{
    public function store(StoreMassSlideImageRequest $request, int $mass, StoreMassSlideImageAction $action): JsonResponse
    {
        return MassSlideImageResource::make($action($mass, $request->uploadedImage()))->response()->setStatusCode(201);
    }

    public function show(int $mass, string $image, OpenMassSlideImageAction $action): StreamedResponse
    {
        return $action($mass, $image);
    }
}
