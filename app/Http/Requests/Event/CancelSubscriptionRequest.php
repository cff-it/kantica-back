<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\SubscriptionCancellationDTO;
use Illuminate\Foundation\Http\FormRequest;

/**
 * « Annuler mon inscription » (KAN-119) : immédiat, pour le compte connecté, avec un message obligatoire au responsable de
 * l'événement (« il faudra le signaler à l'organisateur »).
 */
class CancelSubscriptionRequest extends FormRequest
{
    // La route contrôle déjà le droit (tout membre)
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.SaveSubscriptionRequest::MAX_MESSAGE,],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required' => 'Dites au responsable pourquoi vous annulez votre inscription.',
            'message.string'   => 'Le message doit être un texte.',
            'message.max'      => 'Le message ne doit pas dépasser '.SaveSubscriptionRequest::MAX_MESSAGE.' caractères.',
        ];
    }

    public function toDTO(): SubscriptionCancellationDTO
    {
        return new SubscriptionCancellationDTO(
            eventId: (int) $this->route('event'),
            userId: (int) $this->user()->id,
            message: $this->validated('message'),
        );
    }
}
