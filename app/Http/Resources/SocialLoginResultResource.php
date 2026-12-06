<?php

namespace App\Http\Resources;

use App\DTOs\Auth\SocialLoginResultDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Issue du retour de Google ou Facebook (KAN-2), sans enveloppe `data`, comme la connexion par mot de passe.
 *
 * - `status: "authenticated"` : `token`, le jeton de connexion ;
 * - `status: "confirmation_required"` : aucun compte n'est encore lié à cette identité. `ticket` la désigne pour la suite
 *   (`POST /api/auth/social/register` ou `/link`) ; `identity` dit qui le fournisseur a reconnu ; les trois indicateurs disent
 *   à l'écran quoi proposer.
 *
 * @property SocialLoginResultDTO $resource
 */
class SocialLoginResultResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        if ($this->resource->token !== null) {
            return [
                'status' => 'authenticated',
                'token'  => $this->resource->token,
            ];
        }

        return [
            'status'   => 'confirmation_required',
            'ticket'   => $this->resource->ticket,
            'provider' => $this->resource->identity->provider->value,
            'identity' => [
                'email' => $this->resource->identity->email,
                'name'  => $this->resource->identity->name,
            ],
            // Un compte Kantica porte déjà cette adresse : il se lie, il ne se double pas
            'account_exists'        => $this->resource->accountExists,
            // Ce compte peut être lié sans son mot de passe (le fournisseur fait foi pour l'adresse) ; sinon, mot de passe
            'link_without_password' => $this->resource->linkWithoutPassword,
            // « Créer mon compte » est possible : le fournisseur donne une adresse, qu'aucun compte ne porte
            'can_register'          => $this->resource->canRegister,
        ];
    }
}
