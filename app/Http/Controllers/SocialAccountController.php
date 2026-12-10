<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CompleteSocialLinkAction;
use App\Actions\Auth\ListSocialAccountsAction;
use App\Actions\Auth\StartSocialLinkAction;
use App\Actions\Auth\UnlinkSocialAccountAction;
use App\Enums\SocialProvider;
use App\Http\Requests\Auth\SocialCallbackRequest;
use App\Http\Resources\SocialAccountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// « Comptes liés » du compte connecté (KAN-2) : les comptes Google et Facebook qui permettent de s'y connecter. Aucun
// identifiant de compte dans l'adresse : chacun ne voit et ne change que les siens
class SocialAccountController extends Controller
{
    public function index(Request $request, ListSocialAccountsAction $action): AnonymousResourceCollection
    {
        return SocialAccountResource::collection($action($request->user()));
    }

    /**
     * Adresse du fournisseur où envoyer le navigateur pour lier un de ses comptes, et `state` de la demande.
     */
    public function redirect(Request $request, SocialProvider $provider, StartSocialLinkAction $action): JsonResponse
    {
        $redirect = $action($request->user(), $provider);

        return response()->json(['url' => $redirect->url, 'state' => $redirect->state,]);
    }

    /**
     * Retour du fournisseur : lie l'identité au compte connecté et renvoie « Comptes liés ».
     */
    public function callback(
        SocialCallbackRequest $request,
        SocialProvider $provider,
        CompleteSocialLinkAction $action,
    ): AnonymousResourceCollection {
        return SocialAccountResource::collection($action($request->user(), $request->toDTO($provider)));
    }

    /**
     * Délie le compte du fournisseur et renvoie « Comptes liés ».
     */
    public function destroy(Request $request, SocialProvider $provider, UnlinkSocialAccountAction $action): AnonymousResourceCollection
    {
        return SocialAccountResource::collection($action($request->user(), $provider));
    }
}
