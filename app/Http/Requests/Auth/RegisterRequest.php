<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\RegisterUserDTO;
use App\Http\Requests\Concerns\ValidatesNewPassword;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    use ValidatesNewPassword;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mail'     => ['required', 'string', 'email', 'max:255', 'unique:users,mail',],
            'password' => $this->newPasswordRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'mail.required' => 'L\'adresse email est obligatoire.',
            'mail.email'    => 'L\'adresse email n\'est pas valide.',
            'mail.max'      => 'L\'adresse email ne doit pas dépasser 255 caractères.',
            'mail.unique'   => 'Cette adresse email est déjà utilisée.',
            ...$this->newPasswordMessages(),
        ];
    }

    public function toDTO(): RegisterUserDTO
    {
        return new RegisterUserDTO(
            mail: $this->input('mail'),
            password: $this->input('password'),
        );
    }
}
