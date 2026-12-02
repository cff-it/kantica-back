<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\SetMassPartOrderDTO;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

// Ordre des éléments d'une messe (KAN-107) : la liste complète de leurs identifiants. Qu'elle couvre bien les éléments de la
// messe se vérifie dans SetMassPartOrderAction, qui les lit
class SetMassPartOrderRequest extends FormRequest
{
    private const int MAX_ITEMS = 100;

    private const int MAX_ID = 999_999_999_999_999_999;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return [
            'part_ids'   => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_ITEMS,],
            'part_ids.*' => ['integer', 'min:1', 'max:'.self::MAX_ID, 'distinct',],
        ];
    }

    public function messages(): array
    {
        return [
            'part_ids.required'  => 'L\'ordre des éléments est obligatoire.',
            'part_ids.array'     => 'L\'ordre des éléments est invalide.',
            'part_ids.list'      => 'L\'ordre des éléments est invalide.',
            'part_ids.min'       => 'L\'ordre des éléments est obligatoire.',
            'part_ids.max'       => 'L\'ordre des éléments est invalide.',
            'part_ids.*.integer' => 'Cet élément est invalide.',
            'part_ids.*.min'     => 'Cet élément est invalide.',
            'part_ids.*.max'     => 'Cet élément est invalide.',
            'part_ids.*.distinct' => 'Cet élément est en double.',
        ];
    }

    public function toDTO(): SetMassPartOrderDTO
    {
        return new SetMassPartOrderDTO(
            massId: (int) $this->route('mass'),
            // L'ordre envoyé (les données validées gardent les rangs, pas forcément leur ordre)
            partIds: array_map('intval', array_values($this->input('part_ids'))),
        );
    }
}
