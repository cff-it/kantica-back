<?php

namespace App\Http\Controllers;

use App\Actions\Event\CheckInMemberAction;
use App\Actions\Event\CreateEventAction;
use App\Actions\Event\DeleteEventAction;
use App\Actions\Event\GetEventAction;
use App\Actions\Event\ListAttendanceOverviewAction;
use App\Actions\Event\ListEventAttendancesAction;
use App\Actions\Event\ListEventsAction;
use App\Actions\Event\RecordAttendancesAction;
use App\Actions\Event\SetEventCancellationAction;
use App\Actions\Event\SubscribeToEventAction;
use App\Actions\Event\UpdateEventAction;
use App\Http\Requests\Event\CancelEventRequest;
use App\Http\Requests\Event\CheckInRequest;
use App\Http\Requests\Event\CreateEventRequest;
use App\Http\Requests\Event\ListAttendanceOverviewRequest;
use App\Http\Requests\Event\ListEventsRequest;
use App\Http\Requests\Event\RecordAttendancesRequest;
use App\Http\Requests\Event\SubscribeToEventRequest;
use App\Http\Requests\Event\UpdateEventRequest;
use App\Http\Resources\AttendanceOverviewResource;
use App\Http\Resources\EventAttendanceResource;
use App\Http\Resources\EventDetailResource;
use App\Http\Resources\EventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// `{event}` est l'UUID de l'événement (KAN-117), traduit en identifiant avant le contrôleur (`Route::bind`,
// AppServiceProvider) : 0 pour un UUID inconnu, donc 404
class EventController extends Controller
{
    // Liste des événements (KAN-118) : « À venir » ou « Passés », par type, 20 par page
    public function index(ListEventsRequest $request, ListEventsAction $action): AnonymousResourceCollection
    {
        return EventResource::collection($action($request->toDTO()));
    }

    // Fiche d'un événement (KAN-118), pour tout membre
    public function show(Request $request, int $event, GetEventAction $action): EventDetailResource
    {
        return EventDetailResource::make($action($event, (int) $request->user()->id));
    }

    // « Nouvel événement » : la réponse est la fiche du nouvel événement
    public function store(CreateEventRequest $request, CreateEventAction $create, GetEventAction $show): JsonResponse
    {
        $event = $create($request->toDTO());

        return EventDetailResource::make($show($event->id, (int) $request->user()->id))->response()->setStatusCode(201);
    }

    // « Modifier l'événement » (KAN-117) : la réponse est la fiche à jour
    public function update(
        UpdateEventRequest $request,
        int $event,
        UpdateEventAction $update,
        GetEventAction $show,
    ): EventDetailResource {
        $update($event, $request->toDTO());

        return EventDetailResource::make($show($event, (int) $request->user()->id));
    }

    // « Annuler l'événement » et « Rétablir l'événement » (KAN-117) : la réponse est la fiche à jour
    public function cancel(
        CancelEventRequest $request,
        int $event,
        SetEventCancellationAction $cancel,
        GetEventAction $show,
    ): EventDetailResource {
        $cancel($event, $request->cancelled());

        return EventDetailResource::make($show($event, (int) $request->user()->id));
    }

    // Suppression (KAN-117) : seulement sans présence, inscription ni paiement (sinon 422)
    public function destroy(int $event, DeleteEventAction $action): JsonResponse
    {
        $action($event);

        return response()->json(null, 204);
    }

    public function subscribe(SubscribeToEventRequest $request, int $event, SubscribeToEventAction $action): JsonResponse
    {
        $subscription = $action($request->toDTO());

        return response()->json($subscription, 201);
    }

    public function checkIn(CheckInRequest $request, int $event, CheckInMemberAction $action): JsonResponse
    {
        $check = $action($request->toDTO());

        return response()->json($check, 201);
    }

    // Écran de choix de l'événement des présences : « À saisir », « À venir » et « Déjà saisis »
    public function attendanceOverview(
        ListAttendanceOverviewRequest $request,
        ListAttendanceOverviewAction $action,
    ): AttendanceOverviewResource {
        return AttendanceOverviewResource::make($action($request->toDTO()));
    }

    // Identifiant brut (pas de route model binding) : le refus 403 de la route passe avant tout 404
    public function attendances(int $event, ListEventAttendancesAction $action): EventAttendanceResource
    {
        return EventAttendanceResource::make($action($event));
    }

    public function recordAttendances(RecordAttendancesRequest $request, RecordAttendancesAction $action): EventAttendanceResource
    {
        return EventAttendanceResource::make($action($request->toDTO()));
    }
}
