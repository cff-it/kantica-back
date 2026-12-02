<?php

namespace App\Http\Requests\Liturgy;

use App\Models\Mass;
use App\Support\ChoirTime;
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

    // Deux ans au plus autour du jour de la chorale : chaque date nouvelle appelle l'AELF et prend une place en cache, et
    // « Nouvelle messe » ne propose de nom que pour une date proche (revue de la PR)
    public function rules(): array
    {
        $today = CarbonImmutable::parse(ChoirTime::today());

        return [
            'date'           => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$today->subYears(2)->toDateString(),
                'before_or_equal:'.$today->addYears(2)->toDateString(),
            ],
            'is_sunday_mass' => ['sometimes', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'date.after_or_equal'    => 'La date doit être à moins de deux ans d\'aujourd\'hui.',
            'date.before_or_equal'   => 'La date doit être à moins de deux ans d\'aujourd\'hui.',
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
