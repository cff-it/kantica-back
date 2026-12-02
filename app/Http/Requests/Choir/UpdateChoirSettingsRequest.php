<?php

namespace App\Http\Requests\Choir;

use App\Models\ChoirSetting;
use App\Support\ChoirSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Réglages de la chorale (KAN-106) : seules les clés envoyées changent, les autres restent ; une clé inconnue est refusée.
// Admin et secrétaire (ChoirSettingPolicy::update), contrôlé par la route puis ici
class UpdateChoirSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', ChoirSetting::class);
    }

    public function rules(): array
    {
        return [
            'mass_time' => ['sometimes', 'nullable', 'date_format:H:i',],
            'aelf_zone' => ['sometimes', 'string', Rule::in(ChoirSettings::AELF_ZONES),],
        ];
    }

    public function messages(): array
    {
        return [
            'mass_time.date_format' => 'L\'heure doit être au format HH:MM (de 00:00 à 23:59).',
            'aelf_zone.string'      => 'Ce calendrier liturgique n\'existe pas.',
            'aelf_zone.in'          => 'Ce calendrier liturgique n\'existe pas.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach (array_diff(array_keys($this->all()), ChoirSettings::KEYS) as $key) {
                    $validator->errors()->add((string) $key, 'Ce réglage n\'existe pas.');
                }
            },
        ];
    }

    /**
     * Les réglages envoyés, et eux seuls
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return array_intersect_key($this->validated(), array_flip(ChoirSettings::KEYS));
    }
}
