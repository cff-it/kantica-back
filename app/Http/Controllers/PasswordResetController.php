<?php

namespace App\Http\Controllers;

use App\Actions\Auth\ResetPasswordAction;
use App\Actions\Auth\SendPasswordResetLinkAction;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;

// Mot de passe oublié (KAN-85) : demande du lien, puis nouveau mot de passe
class PasswordResetController extends Controller
{
    /**
     * Envoie un lien de réinitialisation à l'adresse, si elle a un compte.
     *
     * Même réponse que l'adresse ait un compte ou non : elle ne dit pas qui est inscrit.
     *
     * @unauthenticated
     */
    public function forgot(ForgotPasswordRequest $request, SendPasswordResetLinkAction $action): JsonResponse
    {
        $action($request->toDTO());

        return response()->json([
            'message' => 'Si un compte existe avec cette adresse, un lien pour choisir un nouveau mot de passe vient d\'y être envoyé.',
        ]);
    }

    /**
     * Enregistre le nouveau mot de passe choisi depuis le lien reçu par mail.
     *
     * Les connexions ouvertes du compte sont fermées ; la personne se connecte ensuite avec son nouveau mot de passe.
     *
     * @unauthenticated
     */
    public function reset(ResetPasswordRequest $request, ResetPasswordAction $action): JsonResponse
    {
        $action($request->toDTO());

        return response()->json([
            'message' => 'Votre mot de passe a été modifié. Vous pouvez vous connecter.',
        ]);
    }
}
