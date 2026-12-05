<?php

namespace App\Http\Controllers;

use App\Actions\Event\CancelDuesPaymentAction;
use App\Actions\Event\ListEventDuesAction;
use App\Actions\Event\RecordDuesPaymentAction;
use App\DTOs\Event\EventDuesListDTO;
use App\Http\Requests\Event\RecordDuesPaymentRequest;
use App\Http\Resources\EventDuesRowResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Cotisations d'un événement (KAN-120), pour le droit « suivre les cotisations ». `{event}` est l'UUID de l'événement,
// traduit en identifiant avant le contrôleur (`Route::bind`) : 0 pour un UUID inconnu, donc 404. Chaque réponse est le
// tableau à jour : lignes, montant par personne et totaux dans `meta`
class EventDuesController extends Controller
{
    public function index(int $event, ListEventDuesAction $list): AnonymousResourceCollection
    {
        return $this->table($list($event));
    }

    // « Enregistrer un paiement » : 201 et le tableau à jour
    public function record(
        RecordDuesPaymentRequest $request,
        int $event,
        RecordDuesPaymentAction $record,
        ListEventDuesAction $list,
    ): JsonResponse {
        $record($request->toDTO());

        return $this->table($list($event))->response()->setStatusCode(201);
    }

    // « Annuler ce paiement » : le tableau à jour
    public function cancel(
        Request $request,
        int $event,
        int $payment,
        CancelDuesPaymentAction $cancel,
        ListEventDuesAction $list,
    ): AnonymousResourceCollection {
        $cancel($event, $payment, (int) $request->user()->id);

        return $this->table($list($event));
    }

    private function table(EventDuesListDTO $dues): AnonymousResourceCollection
    {
        return EventDuesRowResource::collection($dues->rows)->additional(['meta' => [
            'dues_amount' => $dues->duesAmount,
            'totals'      => $dues->totals(),
        ],]);
    }
}
