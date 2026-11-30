<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\SetMassAnimatorsDTO;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Animateurs d'une messe (KAN-26), choisis par la secrétaire ou l'admin depuis la composition : la liste complète des
 * identifiants de membres. Une liste vide est valide (plus d'animateur) ; l'existence des membres est contrôlée par l'Action.
 */
class SetMassAnimatorsRequest extends FormRequest
{
    // Identifiants bornés comme ceux des routes (18 chiffres), comme la composition (KAN-7) : au-delà, `(int)` saturerait
    private const int MAX_ID = 999_999_999_999_999_999;

    // Défense en profondeur : la route contrôle déjà le rôle (Secrétaire et Admin) avec la Policy
    public function authorize(): bool
    {
        return $this->user()?->can('assignAnimators', Mass::class) ?? false;
    }

    public function rules(): array
    {
        return [
            // `present` et non `required` : la liste vide (retirer tous les animateurs) doit passer
            'member_ids'   => ['present', 'array', 'max:20',],
            'member_ids.*' => ['integer', 'min:1', 'max:'.self::MAX_ID, 'distinct',],
        ];
    }

    public function messages(): array
    {
        return [
            'member_ids.present'    => 'La liste des animateurs est obligatoire.',
            'member_ids.array'      => 'La liste des animateurs doit être un tableau.',
            'member_ids.max'        => 'Une messe ne peut pas avoir plus de 20 animateurs.',
            'member_ids.*.integer'  => 'Chaque identifiant de membre doit être un nombre entier.',
            'member_ids.*.min'      => 'Chaque identifiant de membre doit être supérieur ou égal à 1.',
            'member_ids.*.max'      => 'Chaque identifiant de membre doit faire 18 chiffres au plus.',
            'member_ids.*.distinct' => 'Un membre ne peut animer qu\'une fois la même messe.',
        ];
    }

    public function toDTO(): SetMassAnimatorsDTO
    {
        return new SetMassAnimatorsDTO(
            massId: (int) $this->route('mass'),
            memberIds: array_map('intval', array_values($this->input('member_ids'))),
        );
    }
}
