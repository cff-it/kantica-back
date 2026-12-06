<?php

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\SocialCallbackDTO;
use App\Enums\SocialProvider;
use Illuminate\Foundation\Http\FormRequest;

// Retour de Google ou Facebook (KAN-2) : le code d'autorisation et le `state` lus par l'écran de retour dans son adresse. Ils
// ne se saisissent pas : un message dit que la demande ne vaut plus, et l'écran propose de recommencer. Sert à la connexion
// comme à la liaison depuis « Comptes liés »
class SocialCallbackRequest extends FormRequest
{
    private const string INVALID = 'Cette demande de connexion n\'est pas valide : recommencez.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Un code de Facebook dépasse 300 caractères : la borne ne fait qu'écarter une valeur aberrante
            'code'  => ['required', 'string', 'max:4096',],
            'state' => ['required', 'string', 'max:255',],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required'  => self::INVALID,
            'code.string'    => self::INVALID,
            'code.max'       => self::INVALID,
            'state.required' => self::INVALID,
            'state.string'   => self::INVALID,
            'state.max'      => self::INVALID,
        ];
    }

    public function toDTO(SocialProvider $provider): SocialCallbackDTO
    {
        return new SocialCallbackDTO(
            provider: $provider,
            code: $this->input('code'),
            state: $this->input('state'),
        );
    }
}
