<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\SubscriptionDTO;
use App\Enums\SubscriptionReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * « S'inscrire » et « Modifier mon inscription » (KAN-119) : pour le compte connecté seulement. Motif et message facultatifs ;
 * invités choisis parmi les externes, 10 au plus. Que l'événement accepte les inscriptions, que les invités existent et ne
 * soient pas déjà invités par un autre membre : contrôlé par l'action, dans la transaction qui écrit l'inscription.
 */
class SaveSubscriptionRequest extends FormRequest
{
    public const int MAX_GUESTS = 10;

    public const int MAX_MESSAGE = 1000;

    // La route contrôle déjà le droit (tout membre)
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason'      => ['nullable', Rule::enum(SubscriptionReason::class),],
            'message'     => ['nullable', 'string', 'max:'.self::MAX_MESSAGE,],
            'guest_ids'   => ['nullable', 'array', 'list', 'max:'.self::MAX_GUESTS,],
            // Comme les identifiants des routes (18 chiffres) : au-delà, la comparaison finirait en erreur 500 sous PostgreSQL
            'guest_ids.*' => ['bail', 'integer', 'min:1', 'max:999999999999999999', 'distinct',],
        ];
    }

    public function messages(): array
    {
        return [
            'reason'            => 'Le motif doit être Invitation, Absence possible ou Autre.',
            'message.string'    => 'Le message doit être un texte.',
            'message.max'       => 'Le message ne doit pas dépasser '.self::MAX_MESSAGE.' caractères.',
            'guest_ids.array'   => 'Les invités doivent être une liste.',
            'guest_ids.list'    => 'Les invités doivent être une liste.',
            'guest_ids.max'     => 'Pas plus de '.self::MAX_GUESTS.' invités par inscription.',
            'guest_ids.*.distinct' => 'Un invité est choisi deux fois.',
            'guest_ids.*'       => 'Cet invité n\'existe pas : choisissez-le dans la liste des externes.',
        ];
    }

    public function toDTO(): SubscriptionDTO
    {
        $reason = $this->validated('reason');

        return new SubscriptionDTO(
            eventId: (int) $this->route('event'),
            userId: (int) $this->user()->id,
            reason: $reason === null ? null : SubscriptionReason::from($reason),
            message: $this->validated('message'),
            guestIds: array_map(intval(...), $this->validated('guest_ids') ?? []),
        );
    }
}
