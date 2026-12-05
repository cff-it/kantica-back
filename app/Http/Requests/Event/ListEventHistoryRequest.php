<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\ListEventHistoryDTO;
use App\Http\Requests\Concerns\ValidatesPage;
use App\Models\Event;
use App\Repositories\EventRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Historique des modifications d'un événement (KAN-123) : son responsable et le droit « gérer les événements », comme la
 * liste des inscrits. Le droit dépend de l'événement : il est lu ici (404 s'il n'existe pas), après le contrôle de la route
 * (tout membre, 403 avant tout 404 pour un compte sans rôle). Les lignes des paiements ne se lisent qu'avec, en plus, le droit
 * « suivre les cotisations ».
 */
class ListEventHistoryRequest extends FormRequest
{
    use ValidatesPage;

    public function authorize(EventRepository $events): bool
    {
        $event = $events->findWithoutRelations((int) $this->route('event'));

        return $this->user()?->can('viewHistory', $event) ?? false;
    }

    public function rules(): array
    {
        return ['page' => $this->pageRules(),];
    }

    public function messages(): array
    {
        return $this->pageMessages();
    }

    public function toDTO(): ListEventHistoryDTO
    {
        return new ListEventHistoryDTO(
            eventId: (int) $this->route('event'),
            withPayments: $this->user()->can('trackDues', Event::class),
            page: $this->requestedPage(),
        );
    }
}
