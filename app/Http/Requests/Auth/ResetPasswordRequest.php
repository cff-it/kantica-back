<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ResetPasswordDTO;
use App\Http\Requests\Concerns\ValidatesNewPassword;
use Illuminate\Foundation\Http\FormRequest;

// Nouveau mot de passe choisi depuis le lien reçu par mail (KAN-85) : adresse et jeton du lien, puis le mot de passe, avec
// les règles de l'inscription. L'adresse et le jeton ne se saisissent pas : un message sur l'un d'eux dit que le lien ne sert
// plus, et l'écran propose d'en demander un autre
class ResetPasswordRequest extends FormRequest
{
    use ValidatesNewPassword;

    private const string INVALID_LINK = 'Ce lien de réinitialisation n\'est pas valide : demandez-en un nouveau.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mail'     => ['required', 'string', 'email', 'max:255',],
            'token'    => ['required', 'string', 'max:255',],
            'password' => $this->newPasswordRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'mail.required'  => self::INVALID_LINK,
            'mail.string'    => self::INVALID_LINK,
            'mail.email'     => self::INVALID_LINK,
            'mail.max'       => self::INVALID_LINK,
            'token.required' => self::INVALID_LINK,
            'token.string'   => self::INVALID_LINK,
            'token.max'      => self::INVALID_LINK,
            ...$this->newPasswordMessages(),
        ];
    }

    public function toDTO(): ResetPasswordDTO
    {
        return new ResetPasswordDTO(
            mail: $this->input('mail'),
            token: $this->input('token'),
            password: $this->input('password'),
        );
    }
}
