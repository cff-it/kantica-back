<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CompleteSocialLoginAction;
use App\Actions\Auth\LinkSocialAccountByTicketAction;
use App\Actions\Auth\ListSocialProvidersAction;
use App\Actions\Auth\RegisterWithSocialAccountAction;
use App\Actions\Auth\StartSocialLoginAction;
use App\Enums\SocialProvider;
use App\Http\Requests\Auth\SocialCallbackRequest;
use App\Http\Requests\Auth\SocialLinkRequest;
use App\Http\Requests\Auth\SocialRedirectRequest;
use App\Http\Requests\Auth\SocialRegisterRequest;
use App\Http\Resources\SocialLoginResultResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;

// Connexion par Google ou Facebook (KAN-2), sans compte connecté : fournisseurs proposés, départ vers le fournisseur, retour,
// puis création du compte ou liaison à un compte existant
class SocialAuthController extends Controller
{
    /**
     * Fournisseurs d'identité proposés : ceux dont les clés sont définies.
     *
     * @unauthenticated
     */
    public function providers(ListSocialProvidersAction $action): JsonResponse
    {
        return response()->json(['data' => $action(),]);
    }

    /**
     * Adresse du fournisseur où envoyer le navigateur, et `state` de la demande.
     *
     * L'écran garde le `state` et le compare à celui qui revient avec le code.
     *
     * @unauthenticated
     */
    public function redirect(
        SocialRedirectRequest $request,
        SocialProvider $provider,
        StartSocialLoginAction $action,
    ): JsonResponse {
        $redirect = $action($provider, $request->rerequest());

        return response()->json(['url' => $redirect->url, 'state' => $redirect->state,]);
    }

    /**
     * Retour du fournisseur : connecte le compte lié à l'identité, ou demande une confirmation.
     *
     * @unauthenticated
     */
    public function callback(
        SocialCallbackRequest $request,
        SocialProvider $provider,
        CompleteSocialLoginAction $action,
    ): SocialLoginResultResource {
        return SocialLoginResultResource::make($action($request->toDTO($provider)));
    }

    /**
     * Crée un compte, en attente de validation, depuis l'identité gardée sous le ticket.
     *
     * @unauthenticated
     */
    public function register(SocialRegisterRequest $request, RegisterWithSocialAccountAction $action): JsonResponse
    {
        $registered = $action($request->ticket());

        return response()->json(
            [
                'token' => $registered->token,
                'user'  => UserResource::make($registered->user),
            ],
            201,
        );
    }

    /**
     * Lie l'identité gardée sous le ticket à un compte existant, puis le connecte.
     *
     * @unauthenticated
     */
    public function link(SocialLinkRequest $request, LinkSocialAccountByTicketAction $action): JsonResponse
    {
        $token = $action($request->toDTO());

        return response()->json(['token' => $token,]);
    }
}
