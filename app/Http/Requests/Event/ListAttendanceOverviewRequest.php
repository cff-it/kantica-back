<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\ListAttendanceOverviewDTO;
use App\Http\Requests\Concerns\ValidatesPage;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Écran de choix de l'événement (KAN-12) : filtre `type` (identifiant d'un type d'événement depuis KAN-117 ; sans lui, tous
 * les types) et `page` des événements « Déjà saisis », seul groupe paginé.
 */
class ListAttendanceOverviewRequest extends FormRequest
{
    use ValidatesPage;

    private const int MAX_ID = 999_999_999_999_999_999;

    // Défense en profondeur : la route contrôle déjà le rôle (Bureau et Admin) avec la Policy
    public function authorize(): bool
    {
        return $this->user()?->can('manageAttendances', Event::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', 'bail', 'integer', 'min:1', 'max:'.self::MAX_ID, Rule::exists('event_types', 'id'),],
            'page' => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'type.*' => 'Ce type d\'événement n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListAttendanceOverviewDTO
    {
        $type = $this->input('type');

        return new ListAttendanceOverviewDTO(
            typeId: filled($type) ? (int) $type : null,
            page: $this->requestedPage(),
        );
    }
}
