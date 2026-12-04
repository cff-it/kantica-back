<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ForgotPasswordDTO;
use Illuminate\Foundation\Http\FormRequest;

// Demande d'un lien de réinitialisation du mot de passe (KAN-85). L'adresse est comparée telle quelle, comme à la connexion
// (les espaces autour sont déjà retirés par `TrimStrings`)
class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mail' => ['required', 'string', 'email', 'max:255',],
        ];
    }

    public function messages(): array
    {
        return [
            'mail.required' => 'L\'adresse email est obligatoire.',
            'mail.string'   => 'L\'adresse email n\'est pas valide.',
            'mail.email'    => 'L\'adresse email n\'est pas valide.',
            'mail.max'      => 'L\'adresse email ne doit pas dépasser 255 caractères.',
        ];
    }

    public function toDTO(): ForgotPasswordDTO
    {
        return new ForgotPasswordDTO(
            mail: $this->input('mail'),
        );
    }
}
