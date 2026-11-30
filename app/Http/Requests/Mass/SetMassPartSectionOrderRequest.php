<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\MassSectionOrderItemDTO;
use App\DTOs\Mass\SetMassPartSectionOrderDTO;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

class SetMassPartSectionOrderRequest extends FormRequest
{
    // Une liste plus longue n'a pas de sens pour un cantique (100 sections au plus, KAN-38, chacune répétée au besoin)
    private const int MAX_ITEMS = 200;

    // Identifiants bornés comme ceux des routes (18 chiffres), par cohérence avec le reste de l'API
    private const int MAX_ID = 999_999_999_999_999_999;

    // Composition ouverte aux trois rôles (MassPolicy::update) : contrôlée par la route, puis ici, avec la classe
    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    // La liste complète, dans l'ordre de chant. Qu'elle couvre bien les sections du cantique de la partie se vérifie dans
    // SetMassPartSectionOrderAction, qui lit le cantique
    public function rules(): array
    {
        return [
            'items'              => ['present', 'array', 'max:'.self::MAX_ITEMS,],
            'items.*'            => ['array',],
            'items.*.section_id' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ID,],
            'items.*.selected'   => ['required', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'items.present'               => 'L\'ordre des sections est obligatoire.',
            'items.array'                 => 'L\'ordre des sections est invalide.',
            'items.max'                   => 'L\'ordre ne peut pas dépasser '.self::MAX_ITEMS.' sections.',
            'items.*.array'               => 'L\'ordre des sections est invalide.',
            'items.*.section_id.required' => 'Chaque élément doit indiquer sa section.',
            'items.*.section_id.integer'  => 'La section est invalide.',
            'items.*.section_id.min'      => 'La section est invalide.',
            'items.*.section_id.max'      => 'La section est invalide.',
            'items.*.selected.required'   => 'Chaque élément doit indiquer s\'il est chanté.',
            'items.*.selected.boolean'    => 'L\'indication « chantée » est invalide.',
        ];
    }

    public function toDTO(): SetMassPartSectionOrderDTO
    {
        return new SetMassPartSectionOrderDTO(
            massId: (int) $this->route('mass'),
            partId: (int) $this->route('part'),
            items: array_map(
                fn (array $item) => new MassSectionOrderItemDTO(
                    sectionId: (int) $item['section_id'],
                    selected: filter_var($item['selected'], FILTER_VALIDATE_BOOLEAN),
                ),
                array_values($this->input('items', [])),
            ),
        );
    }
}
