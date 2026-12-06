<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

// Départ vers Google ou Facebook depuis l'écran de connexion (KAN-2). `rerequest` redemande au fournisseur une permission
// déjà refusée : l'adresse, chez Facebook, quand la personne revient sans elle et choisit « Réessayer »
class SocialRedirectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rerequest' => ['sometimes', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'rerequest.boolean' => 'La demande n\'est pas valide.',
        ];
    }

    public function rerequest(): bool
    {
        return $this->boolean('rerequest');
    }
}
