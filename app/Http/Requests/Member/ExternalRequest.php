<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\ExternalDTO;
use App\Enums\ExternalType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fiche d'un externe (KAN-115), à l'ajout (CreateExternalRequest) et à la modification (UpdateExternalRequest), qui la remplace
 * entièrement : nom et type obligatoires ; prénom, membre de rattachement (identifiant du compte, comme les membres d'une
 * commission) et téléphone facultatifs, un champ facultatif absent ou vide étant effacé. Ni adresse mail, ni mot de passe, ni
 * pupitre (décision du cadrage du lot 7) : une telle clé est ignorée. Que le membre de rattachement fasse partie de la chorale
 * se contrôle dans la transaction qui écrit l'externe (ExternalMemberService).
 */
abstract class ExternalRequest extends FormRequest
{
    // Mêmes bornes que la fiche d'un membre (MemberRecordRequest)
    private const int NAME_MAX_LENGTH = 100;

    private const int PHONE_MAX_LENGTH = 30;

    // Identifiants bornés comme ceux des routes (18 chiffres) : au-delà, `(int)` saturerait
    private const int MAX_ID = 999_999_999_999_999_999;

    // Externe modifié, ou null à l'ajout
    abstract protected function externalId(): ?int;

    // Les espaces autour des valeurs sont déjà retirés, et une chaîne vide devient null (middlewares TrimStrings et
    // ConvertEmptyStringsToNull)
    public function rules(): array
    {
        return [
            'last_name'  => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH,],
            'first_name' => ['nullable', 'string', 'max:'.self::NAME_MAX_LENGTH,],
            'type'       => ['required', Rule::enum(ExternalType::class),],
            'member_id'  => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_ID,],
            'phone'      => ['nullable', 'string', 'max:'.self::PHONE_MAX_LENGTH,],
        ];
    }

    public function messages(): array
    {
        return [
            'last_name.required' => 'Le nom est obligatoire.',
            'last_name.string'   => 'Le nom doit être un texte.',
            'last_name.max'      => 'Le nom ne peut pas dépasser :max caractères.',
            'first_name.string'  => 'Le prénom doit être un texte.',
            'first_name.max'     => 'Le prénom ne peut pas dépasser :max caractères.',
            'type.required'      => 'Le type est obligatoire.',
            'type.enum'          => 'Le type doit être Famille, Invité ou Musicien.',
            'member_id.integer'  => 'Le membre de rattachement doit être désigné par son identifiant, un nombre entier.',
            'member_id.min'      => 'L\'identifiant du membre de rattachement doit être supérieur ou égal à 1.',
            'member_id.max'      => 'L\'identifiant du membre de rattachement doit faire 18 chiffres au plus.',
            'phone.string'       => 'Le téléphone doit être un texte.',
            'phone.max'          => 'Le téléphone ne peut pas dépasser :max caractères.',
        ];
    }

    public function toDTO(): ExternalDTO
    {
        $memberId = $this->validated('member_id');

        return new ExternalDTO(
            id: $this->externalId(),
            lastName: $this->validated('last_name'),
            firstName: $this->validated('first_name'),
            type: ExternalType::from($this->validated('type')),
            memberId: $memberId === null ? null : (int) $memberId,
            phone: $this->validated('phone'),
        );
    }
}
