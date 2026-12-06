<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

// Création d'un compte depuis une identité Google ou Facebook en attente (KAN-2) : le ticket remis au retour du fournisseur.
// Rien d'autre ne se saisit : l'adresse et le nom viennent de l'identité gardée sous ce ticket
class SocialRegisterRequest extends FormRequest
{
    private const string INVALID = 'Cette demande n\'est pas valide : recommencez la connexion.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket' => ['required', 'string', 'max:255',],
        ];
    }

    public function messages(): array
    {
        return [
            'ticket.required' => self::INVALID,
            'ticket.string'   => self::INVALID,
            'ticket.max'      => self::INVALID,
        ];
    }

    public function ticket(): string
    {
        return $this->input('ticket');
    }
}
