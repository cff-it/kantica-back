<?php

namespace App\Http\Requests\Event;

use App\Repositories\EventRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Liste des inscrits d'un événement (KAN-119) : son responsable, et le droit « gérer les événements ». Le droit dépend de
 * l'événement : il est lu ici (404 s'il n'existe pas), après le contrôle de la route (tout membre, 403 avant tout 404 pour un
 * compte sans rôle).
 */
class ListEventSubscriptionsRequest extends FormRequest
{
    public function authorize(EventRepository $events): bool
    {
        $event = $events->findWithoutRelations((int) $this->route('event'));

        return $this->user()?->can('viewSubscriptions', $event) ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
