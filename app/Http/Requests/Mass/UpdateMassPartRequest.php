<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\UpdateMassPartDTO;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// Élément d'une messe modifié (KAN-107) : son libellé et son texte (prière, annonce, lecture…), et « Projeter » (KAN-112) ; l'un
// ou l'autre, ou plusieurs. Qu'il accepte un texte, ou se projette, se vérifie dans UpdateMassPartAction, qui lit l'élément
class UpdateMassPartRequest extends FormRequest
{
    // Une lecture complète (KAN-109 : textes de l'AELF) tient largement dans cette borne
    private const int TEXT_MAX_LENGTH = 20000;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    protected function prepareForValidation(): void
    {
        foreach (['label', 'text',] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) === '' ? null : $this->input($field),]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:100',],
            'text'  => ['sometimes', 'nullable', 'string', 'max:'.self::TEXT_MAX_LENGTH,],
            'projected' => ['sometimes', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'label.required' => 'Le libellé est obligatoire.',
            'label.string'   => 'Le libellé est invalide.',
            'label.max'      => 'Le libellé ne peut pas dépasser 100 caractères.',
            'text.string'    => 'Le texte est invalide.',
            'text.max'       => 'Le texte ne peut pas dépasser '.self::TEXT_MAX_LENGTH.' caractères.',
            'projected.boolean' => '« Projeter » doit être coché ou non.',
        ];
    }

    // Rien à modifier : ni libellé, ni texte, ni « Projeter » envoyé
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (!$this->exists('label') && !$this->exists('text') && !$this->exists('projected')) {
                    $validator->errors()->add('label', 'Envoyez un libellé, un texte ou « Projeter ».');
                }
            },
        ];
    }

    public function toDTO(): UpdateMassPartDTO
    {
        return new UpdateMassPartDTO(
            massId: (int) $this->route('mass'),
            partId: (int) $this->route('part'),
            hasLabel: $this->exists('label'),
            label: $this->exists('label') ? trim((string) $this->input('label')) : null,
            hasText: $this->exists('text'),
            text: $this->input('text'),
            hasProjected: $this->exists('projected'),
            projected: $this->boolean('projected'),
        );
    }
}
