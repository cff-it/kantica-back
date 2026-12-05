<?php

namespace App\Http\Controllers;

use App\Actions\Event\CancelOwnSubscriptionAction;
use App\Actions\Event\GetEventAction;
use App\Actions\Event\ListEventSubscriptionsAction;
use App\Actions\Event\SaveOwnSubscriptionAction;
use App\Http\Requests\Event\CancelSubscriptionRequest;
use App\Http\Requests\Event\ListEventSubscriptionsRequest;
use App\Http\Requests\Event\SaveSubscriptionRequest;
use App\Http\Resources\EventDetailResource;
use App\Http\Resources\EventSubscriptionResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Inscriptions aux événements (KAN-119). `{event}` est l'UUID de l'événement, traduit en identifiant avant le contrôleur
// (`Route::bind`) : 0 pour un UUID inconnu, donc 404
class EventSubscriptionController extends Controller
{
    // Liste des inscrits, pour le responsable et le droit « gérer les événements » : en cours, puis annulées
    public function index(
        ListEventSubscriptionsRequest $request,
        int $event,
        ListEventSubscriptionsAction $action,
    ): AnonymousResourceCollection {
        $list = $action($event);

        return EventSubscriptionResource::collection($list->subscriptions)->additional(['meta' => [
            'subscriptions_count' => $list->subscriptionsCount,
            'guests_count'        => $list->guestsCount,
            'cancelled_count'     => $list->cancelledCount,
        ],]);
    }

    // « S'inscrire » et « Modifier mon inscription » : la réponse est la fiche à jour
    public function save(
        SaveSubscriptionRequest $request,
        int $event,
        SaveOwnSubscriptionAction $save,
        GetEventAction $show,
    ): EventDetailResource {
        $save($request->toDTO());

        return EventDetailResource::make($show($event, (int) $request->user()->id));
    }

    // « Annuler mon inscription » : la réponse est la fiche à jour
    public function cancel(
        CancelSubscriptionRequest $request,
        int $event,
        CancelOwnSubscriptionAction $cancel,
        GetEventAction $show,
    ): EventDetailResource {
        $cancel($request->toDTO());

        return EventDetailResource::make($show($event, (int) $request->user()->id));
    }
}
