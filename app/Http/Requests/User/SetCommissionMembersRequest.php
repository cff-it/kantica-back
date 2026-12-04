<?php

namespace App\Http\Requests\User;

use App\DTOs\User\SetCommissionMembersDTO;
use App\Repositories\CommissionRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Membres d'une commission (KAN-114) : la liste complète des identifiants de comptes, comme les animateurs d'une messe
 * (KAN-26). Une liste vide est valide (plus aucun membre) ; l'existence des membres est contrôlée par l'Action.
 */
class SetCommissionMembersRequest extends FormRequest
{
    // Identifiants bornés comme ceux des routes (18 chiffres) : au-delà, `(int)` saturerait
    private const int MAX_ID = 999_999_999_999_999_999;

    // Autant que la saisie des présences (KAN-12) : toute la chorale peut entrer dans une commission
    private const int MAX_MEMBERS = 1000;

    // La commission est lue ici, avant la validation (404 même avec une liste invalide) ; le droit est déjà contrôlé par la
    // route
    public function authorize(CommissionRepository $commissions): bool
    {
        $commissions->findById((int) $this->route('commission'));

        return $this->user()->can('manage-rights');
    }

    public function rules(): array
    {
        return [
            // `present` et non `required` : la liste vide doit passer
            'member_ids'   => ['present', 'array', 'max:'.self::MAX_MEMBERS,],
            'member_ids.*' => ['integer', 'min:1', 'max:'.self::MAX_ID, 'distinct',],
        ];
    }

    public function messages(): array
    {
        return [
            'member_ids.present'    => 'La liste des membres est obligatoire.',
            'member_ids.array'      => 'La liste des membres doit être un tableau.',
            'member_ids.max'        => 'Une commission ne peut pas avoir plus de :max membres.',
            'member_ids.*.integer'  => 'Chaque identifiant de membre doit être un nombre entier.',
            'member_ids.*.min'      => 'Chaque identifiant de membre doit être supérieur ou égal à 1.',
            'member_ids.*.max'      => 'Chaque identifiant de membre doit faire 18 chiffres au plus.',
            'member_ids.*.distinct' => 'Un membre est choisi deux fois.',
        ];
    }

    public function toDTO(): SetCommissionMembersDTO
    {
        return new SetCommissionMembersDTO(
            commissionId: (int) $this->route('commission'),
            memberIds: array_map('intval', array_values($this->validated('member_ids'))),
        );
    }
}
