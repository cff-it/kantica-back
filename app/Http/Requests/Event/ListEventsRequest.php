<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\ListEventsDTO;
use App\Http\Requests\Concerns\ValidatesPage;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Liste des événements (KAN-118) : `period` (`upcoming`, par défaut, ou `past`), `type` (identifiant d'un type ; sans lui,
 * tous les types) et `page`.
 */
class ListEventsRequest extends FormRequest
{
    use ValidatesPage;

    public const array PERIODS = ['upcoming', 'past',];

    private const int MAX_ID = 999_999_999_999_999_999;

    // Défense en profondeur : la route contrôle déjà le rôle avec la Policy
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Event::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(self::PERIODS),],
            'type'   => ['nullable', 'bail', 'integer', 'min:1', 'max:'.self::MAX_ID, Rule::exists('event_types', 'id'),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'period.in' => 'La période doit être « upcoming » (à venir) ou « past » (passés).',
            'type.*'    => 'Ce type d\'événement n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListEventsDTO
    {
        $type = $this->input('type');

        return new ListEventsDTO(
            period: $this->input('period') ?: 'upcoming',
            typeId: filled($type) ? (int) $type : null,
            page: $this->requestedPage(),
            userId: (int) $this->user()->id,
        );
    }
}
