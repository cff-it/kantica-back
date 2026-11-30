<?php

namespace App\Http\Controllers;

use App\Actions\Mass\ShowPublicMassAction;
use App\Actions\Mass\ShowPublicMassLyricsAction;
use App\Http\Resources\PublicMassLyricsResource;
use App\Http\Resources\PublicMassResource;

// Programme public d'une messe (KAN-11) : sans connexion, par le jeton du lien de partage
class PublicMassController extends Controller
{
    public function show(string $token, ShowPublicMassAction $action): PublicMassResource
    {
        return PublicMassResource::make($action($token));
    }

    // Paroles d'un cantique (lien « Paroles »), dans l'ordre de chant de la messe
    public function lyrics(string $token, int $part, ShowPublicMassLyricsAction $action): PublicMassLyricsResource
    {
        return PublicMassLyricsResource::make($action($token, $part));
    }
}
