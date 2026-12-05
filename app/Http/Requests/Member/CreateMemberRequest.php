<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\CreateMemberDTO;
use App\Repositories\UserRepository;
use Closure;

/**
 * Ajout d'un membre par le bureau ou l'admin (KAN-89) : l'email du compte et la fiche de recensement complète, avec
 * les mêmes champs et les mêmes validations que la modification de fiche (voir MemberRecordRequest : seuls le nom et le
 * prénom sont obligatoires).
 *
 * L'email est l'identifiant de connexion. Il est facultatif (correction hors ticket du 5 décembre 2026) : sans lui, le
 * compte est créé sans connexion possible ni invitation. Il ne pourra plus être modifié ni ajouté ensuite. La photo n'est
 * pas gérée.
 */
class CreateMemberRequest extends MemberRecordRequest
{
    // L'email est écrit en minuscules, comme à l'import des membres (KAN-31) : « Hanta@Mail.com » et « hanta@mail.com »
    // sont la même adresse. Une adresse vide est déjà null (middleware ConvertEmptyStringsToNull) : pas d'email
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mail'))) {
            $this->merge(['mail' => mb_strtolower(trim($this->input('mail'))),]);
        }
    }

    public function rules(): array
    {
        return [
            'mail' => [
                'bail',
                'nullable',
                'string',
                'email',
                'max:255',
                // Insensible à la casse : un compte inscrit avec « Hanta@Mail.com » bloque aussi « hanta@mail.com »
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (app(UserRepository::class)->existingMails([$value,]) !== []) {
                        $fail('Cette adresse email est déjà utilisée.');
                    }
                },
            ],
            ...parent::rules(),
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'mail.email'    => 'L\'adresse email n\'est pas valide.',
            'mail.max'      => 'L\'adresse email ne doit pas dépasser 255 caractères.',
        ];
    }

    public function toDTO(): CreateMemberDTO
    {
        return new CreateMemberDTO(
            mail: $this->input('mail'),
            record: $this->record(),
        );
    }
}
