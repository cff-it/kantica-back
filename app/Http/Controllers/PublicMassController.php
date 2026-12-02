<?php

namespace App\Http\Controllers;

use App\Actions\Mass\ResolveLegacyMassLinkAction;
use App\Actions\Mass\ShowPublicMassAction;
use App\Actions\Mass\ShowPublicMassLyricsAction;
use App\Http\Resources\PublicMassLinkResource;
use App\Http\Resources\PublicMassLyricsResource;
use App\Http\Resources\PublicMassResource;

// Programme public d'une messe (KAN-11) : sans connexion, par l'UUID de l'adresse de la messe (KAN-105)
class PublicMassController extends Controller
{
    public function show(string $uuid, ShowPublicMassAction $action): PublicMassResource
    {
        return PublicMassResource::make($action($uuid));
    }

    // Paroles d'un cantique (lien « Paroles »), dans l'ordre de chant de la messe
    public function lyrics(string $uuid, int $part, ShowPublicMassLyricsAction $action): PublicMassLyricsResource
    {
        return PublicMassLyricsResource::make($action($uuid, $part));
    }

    // Ancien lien de partage (KAN-11) : l'UUID de la messe, pour aller à sa nouvelle adresse
    public function legacy(string $token, ResolveLegacyMassLinkAction $action): PublicMassLinkResource
    {
        return PublicMassLinkResource::make($action($token));
    }
}
