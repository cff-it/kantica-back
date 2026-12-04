<?php

namespace App\Http\Requests\Event;

use App\Repositories\EventRepository;
use Illuminate\Foundation\Http\FormRequest;

// « Annuler l'événement » et « Rétablir l'événement » (KAN-117) : `{cancelled: true|false}`
class CancelEventRequest extends FormRequest
{
    // L'événement est lu ici (404 s'il n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(EventRepository $events): bool
    {
        return $this->user()?->can('update', $events->findWithoutRelations((int) $this->route('event'))) ?? false;
    }

    public function rules(): array
    {
        return [
            'cancelled' => ['required', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'cancelled.required' => 'Dites si l\'événement est annulé ou non.',
            'cancelled.boolean'  => 'L\'annulation doit valoir vrai ou faux.',
        ];
    }

    public function cancelled(): bool
    {
        return $this->boolean('cancelled');
    }
}
