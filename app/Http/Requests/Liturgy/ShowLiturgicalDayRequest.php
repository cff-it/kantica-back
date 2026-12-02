<?php

namespace App\Http\Requests\Liturgy;

use App\Models\Mass;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

// Jour liturgique d'une date (KAN-109) : le nom que « Nouvelle messe » propose. Lu par les trois rôles, comme les messes
// (MassPolicy::viewAny, contrôlé par la route puis ici). `?is_sunday_mass=1` : une messe dominicale du samedi prend le dimanche
class ShowLiturgicalDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Mass::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['date' => $this->route('date'),]);
    }

    public function rules(): array
    {
        return [
            'date'           => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31',],
            'is_sunday_mass' => ['sometimes', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'date.*'                 => 'La date est invalide.',
            'is_sunday_mass.boolean' => 'La case « Messe dominicale » doit être cochée ou non.',
        ];
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->validated('date'));
    }

    public function isSundayMass(): bool
    {
        return $this->boolean('is_sunday_mass');
    }
}
