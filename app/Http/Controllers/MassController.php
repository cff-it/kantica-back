<?php

namespace App\Http\Controllers;

use App\Actions\Mass\AddMassPartAction;
use App\Actions\Mass\AssignSongToMassPartAction;
use App\Actions\Mass\BuildMassProgramAction;
use App\Actions\Mass\CreateMassAction;
use App\Actions\Mass\DeleteMassAction;
use App\Actions\Mass\DuplicateMassAction;
use App\Actions\Mass\FetchMassReadingsAction;
use App\Actions\Mass\GenerateMassPptxAction;
use App\Actions\Mass\ListMassesAction;
use App\Actions\Mass\RemoveMassPartAction;
use App\Actions\Mass\RemoveSongFromMassPartAction;
use App\Actions\Mass\SetMassAnimatorsAction;
use App\Actions\Mass\SetMassPartOrderAction;
use App\Actions\Mass\SetMassPartSectionOrderAction;
use App\Actions\Mass\SetMassStatusAction;
use App\Actions\Mass\ShowMassAction;
use App\Actions\Mass\UpdateMassAction;
use App\Actions\Mass\UpdateMassPartAction;
use App\Http\Requests\Mass\AddMassPartRequest;
use App\Http\Requests\Mass\AssignSongToMassPartRequest;
use App\Http\Requests\Mass\CreateMassRequest;
use App\Http\Requests\Mass\DeleteMassRequest;
use App\Http\Requests\Mass\DuplicateMassRequest;
use App\Http\Requests\Mass\FetchMassReadingsRequest;
use App\Http\Requests\Mass\ListMassesRequest;
use App\Http\Requests\Mass\SetMassAnimatorsRequest;
use App\Http\Requests\Mass\SetMassPartOrderRequest;
use App\Http\Requests\Mass\SetMassPartSectionOrderRequest;
use App\Http\Requests\Mass\UpdateMassPartRequest;
use App\Http\Requests\Mass\UpdateMassRequest;
use App\Http\Requests\Mass\UpdateMassStatusRequest;
use App\Http\Resources\MassProgramResource;
use App\Http\Resources\MassResource;
use App\Http\Resources\MassStatusResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

class MassController extends Controller
{
    // Liste des messes (KAN-21) : `?period=upcoming|past` (« À venir » par défaut) et `?page=`, 20 par page
    public function index(ListMassesRequest $request, ListMassesAction $action): AnonymousResourceCollection
    {
        return MassResource::collection($action($request->toDTO()));
    }

    // Messe composée (KAN-7, KAN-17) : parties dans l'ordre, cantique et ordre de chant de chacune
    public function show(int $mass, ShowMassAction $action): MassResource
    {
        return MassResource::make($action($mass));
    }

    // Nouvelle messe (KAN-21) : 201, avec ses parties vides ; le front ouvre ensuite sa composition
    public function store(CreateMassRequest $request, CreateMassAction $action): JsonResponse
    {
        $created = $action($request->toDTO(), $request->user());

        // `meta.readings` (KAN-109) : issue de la récupération des lectures du jour
        return MassResource::make($created->mass)
            ->additional(['meta' => ['readings' => $created->readings->value,],])
            ->response()
            ->setStatusCode(201);
    }

    // Copie d'une messe (KAN-24) : 201, avec ses parties ; le front ouvre ensuite la composition de la copie
    public function duplicate(DuplicateMassRequest $request, int $mass, DuplicateMassAction $action): JsonResponse
    {
        $copy = $action($mass, $request->toDTO(), $request->user());

        return MassResource::make($copy->mass)
            ->additional(['meta' => ['readings' => $copy->readings->value,],])
            ->response()
            ->setStatusCode(201);
    }

    // Lectures du jour (KAN-109) : récupérées de l'AELF et copiées dans les éléments ; la réponse est la messe composée.
    // 503 (`AELF_UNAVAILABLE`) si l'AELF ne répond pas, 422 sans lecture ce jour-là ou sans élément qui en reçoive
    public function readings(FetchMassReadingsRequest $request, int $mass, FetchMassReadingsAction $action): MassResource
    {
        return MassResource::make($action($mass));
    }

    public function update(UpdateMassRequest $request, int $mass, UpdateMassAction $action): MassResource
    {
        $updated = $action($mass, $request->toDTO());

        // `meta.readings` (KAN-109) : issue de la nouvelle récupération des lectures, quand leur jour a changé
        return MassResource::make($updated->mass)
            ->additional($updated->readings === null ? [] : ['meta' => ['readings' => $updated->readings->value,],]);
    }

    // Réservée au créateur de la messe et à l'admin : contrôlé par DeleteMassRequest, avec la messe
    public function destroy(DeleteMassRequest $request, int $mass, DeleteMassAction $action): JsonResponse
    {
        $action($mass);

        return response()->json(null, 204);
    }

    // Élément ajouté à la messe (KAN-107), en dernier ; la réponse est la messe composée
    public function addPart(AddMassPartRequest $request, int $mass, AddMassPartAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
    }

    // Libellé et texte d'un élément (KAN-107) ; la réponse est la messe composée
    public function updatePart(UpdateMassPartRequest $request, int $mass, int $part, UpdateMassPartAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
    }

    // Élément retiré de la messe (KAN-107) ; la réponse est la messe composée
    public function removePart(int $mass, int $part, RemoveMassPartAction $action): MassResource
    {
        return MassResource::make($action($mass, $part));
    }

    // Ordre des éléments (KAN-107, glisser-déposer) ; la réponse est la messe composée
    public function setPartOrder(SetMassPartOrderRequest $request, int $mass, SetMassPartOrderAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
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

    // Animateurs (KAN-26) : la liste complète, choisie par la secrétaire ou l'admin ; la réponse est la messe composée
    public function setAnimators(SetMassAnimatorsRequest $request, int $mass, SetMassAnimatorsAction $action): MassResource
    {
        return MassResource::make($action($request->toDTO()));
    }

    // Statut du programme (KAN-110) : brouillon ou prêt ; la réponse porte le statut affiché
    public function setStatus(int $mass, UpdateMassStatusRequest $request, SetMassStatusAction $action): MassStatusResource
    {
        return MassStatusResource::make($action($mass, $request->status()));
    }

    // Programme de la messe (KAN-5) : parties numérotées et diapositives du PPTX, pour l'écran « Programme »
    public function program(int $mass, BuildMassProgramAction $action): MassProgramResource
    {
        return MassProgramResource::make($action($mass));
    }

    // PPTX de la messe (KAN-19) : téléchargé sous le nom « 2026-11-29-1er-dimanche-de-l-avent.pptx »
    public function generatePptx(int $mass, GenerateMassPptxAction $action): Response
    {
        $file = $action($mass);

        return response($file->content, 200, [
            'Content-Type'        => $file->mimeType,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->filename),
        ]);
    }
}
