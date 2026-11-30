<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\ListMassesDTO;
use App\Enums\MassPeriod;
use App\Http\Requests\Concerns\ValidatesPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListMassesRequest extends FormRequest
{
    use ValidatesPage;

    // L'accès (tout compte validé qui a un rôle) est contrôlé par la Policy sur la route
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Onglets de la liste : « À venir » (`upcoming`, par défaut) ou « Passées » (`past`)
            'period' => ['nullable', Rule::enum(MassPeriod::class),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'period.enum' => 'La période doit être « upcoming » ou « past ».',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListMassesDTO
    {
        $period = $this->input('period');

        return new ListMassesDTO(
            period: $period === null ? MassPeriod::Upcoming : MassPeriod::from($period),
            page: $this->requestedPage(),
        );
    }
}
