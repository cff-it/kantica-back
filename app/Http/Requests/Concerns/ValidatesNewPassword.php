<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rules\Password;

// Mot de passe choisi par la personne, à l'inscription et après un mot de passe oublié (KAN-85) : mêmes règles et mêmes
// messages partout. Les règles (8 caractères, majuscule, minuscule, chiffre, caractère spécial) sont celles de
// `Password::defaults()` (KAN-28, AppServiceProvider) ; la confirmation arrive dans `password_confirmation`
trait ValidatesNewPassword
{
    /**
     * @return list<mixed>
     */
    protected function newPasswordRules(): array
    {
        return ['required', 'string', 'confirmed', Password::defaults(),];
    }

    /**
     * @return array<string, string>
     */
    protected function newPasswordMessages(): array
    {
        return [
            'password.required'         => 'Le mot de passe est obligatoire.',
            'password.string'           => 'Le mot de passe doit être un texte.',
            'password.min'              => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed'        => 'La confirmation du mot de passe ne correspond pas.',
            'password.password.mixed'   => 'Le mot de passe doit contenir au moins une majuscule et une minuscule.',
            'password.password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
            'password.password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
            'password.password.symbols' => 'Le mot de passe doit contenir au moins un caractère spécial.',
        ];
    }
}
