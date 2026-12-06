<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\SocialLinkDTO;
use Illuminate\Foundation\Http\FormRequest;

// Liaison d'une identité Google ou Facebook en attente à un compte Kantica existant (KAN-2) : le ticket, et l'adresse et le
// mot de passe du compte, ensemble ou pas du tout (sans eux, la liaison n'est acceptée que si le fournisseur fait foi pour
// l'adresse du compte). L'adresse est comparée telle quelle, comme à la connexion
class SocialLinkRequest extends FormRequest
{
    private const string INVALID = 'Cette demande n\'est pas valide : recommencez la connexion.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticket'   => ['required', 'string', 'max:255',],
            'mail'     => ['nullable', 'required_with:password', 'string', 'email', 'max:255',],
            'password' => ['nullable', 'required_with:mail', 'string', 'max:255',],
        ];
    }

    public function messages(): array
    {
        return [
            'ticket.required'        => self::INVALID,
            'ticket.string'          => self::INVALID,
            'ticket.max'             => self::INVALID,
            'mail.required_with'     => 'L\'adresse email est obligatoire.',
            'mail.string'            => 'L\'adresse email n\'est pas valide.',
            'mail.email'             => 'L\'adresse email n\'est pas valide.',
            'mail.max'               => 'L\'adresse email ne doit pas dépasser 255 caractères.',
            'password.required_with' => 'Le mot de passe est obligatoire.',
            'password.string'        => 'Le mot de passe doit être un texte.',
            'password.max'           => 'Le mot de passe ne doit pas dépasser 255 caractères.',
        ];
    }

    public function toDTO(): SocialLinkDTO
    {
        return new SocialLinkDTO(
            ticket: $this->input('ticket'),
            mail: $this->input('mail'),
            password: $this->input('password'),
        );
    }
}
