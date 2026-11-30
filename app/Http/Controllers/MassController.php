<?php

namespace App\Http\Controllers;

use App\Actions\Mass\AssignSongToMassPartAction;
use App\Actions\Mass\CreateMassAction;
use App\Actions\Mass\DeleteMassAction;
use App\Actions\Mass\GeneratePptxAction;
use App\Actions\Mass\ListMassesAction;
use App\Actions\Mass\RemoveSongFromMassPartAction;
use App\Actions\Mass\SetMassPartSectionOrderAction;
use App\Actions\Mass\UpdateMassAction;
use App\Http\Requests\Mass\AssignSongToMassPartRequest;
use App\Http\Requests\Mass\CreateMassRequest;
use App\Http\Requests\Mass\DeleteMassRequest;
use App\Http\Requests\Mass\ListMassesRequest;
use App\Http\Requests\Mass\SetMassPartSectionOrderRequest;
use App\Http\Requests\Mass\UpdateMassRequest;
use App\Http\Resources\MassResource;
use App\Repositories\MassRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MassController extends Controller
{
    // Liste des messes (KAN-21) : `?period=upcoming|past` (« À venir » par défaut) et `?page=`, 20 par page
    public function index(ListMassesRequest $request, ListMassesAction $action): AnonymousResourceCollection
    {
        return MassResource::collection($action($request->toDTO()));
    }

    // Messe composée (KAN-7, KAN-17) : parties dans l'ordre, cantique et ordre de chant de chacune
    public function show(int $mass, MassRepository $masses): MassResource
    {
        return MassResource::make($masses->findWithComposition($mass));
    }

    // Nouvelle messe (KAN-21) : 201, avec ses parties vides ; le front ouvre ensuite sa composition
    public function store(CreateMassRequest $request, CreateMassAction $action): JsonResponse
    {
        $mass = $action($request->toDTO(), $request->user());

        return MassResource::make($mass)->response()->setStatusCode(201);
    }

    public function update(UpdateMassRequest $request, int $mass, UpdateMassAction $action): MassResource
    {
        return MassResource::make($action($mass, $request->toDTO()));
    }

    // Réservée au créateur de la messe et à l'admin : contrôlé par DeleteMassRequest, avec la messe
    public function destroy(DeleteMassRequest $request, int $mass, DeleteMassAction $action): JsonResponse
    {
        $action($mass);

        return response()->json(null, 204);
    }

    // Cantique d'une partie (KAN-7) : associé ou remplacé ; la réponse est la messe composée
    public function assignSong(AssignSongToMassPartRequest $request, int $mass, int $part, AssignSongToMassPartAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
    }

    // Cantique retiré d'une partie (KAN-7) ; la réponse est la messe composée
    public function removeSong(int $mass, int $part, RemoveSongFromMassPartAction $action): MassResource
    {
        return MassResource::make($action($mass, $part));
    }

    // Ordre de chant des sections du cantique d'une partie (KAN-17) ; la réponse est la messe composée
    public function setSectionOrder(SetMassPartSectionOrderRequest $request, int $mass, int $part, SetMassPartSectionOrderAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
    }

    public function generatePptx(int $mass, GeneratePptxAction $action): BinaryFileResponse
    {
        $path = $action($mass);

        return response()->download($path);
    }
}
