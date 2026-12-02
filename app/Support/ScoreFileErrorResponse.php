<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Erreur à l'ouverture d'une partition (KAN-100). L'adresse s'ouvre dans un nouvel onglet, où la page d'erreur de Laravel
// s'afficherait en anglais (« 403 Invalid signature. ») : un texte simple en français dit plutôt quoi faire. Lien expiré
// (2 heures, 10 minutes pour l'adresse de l'admin d'une partition masquée) : recharger le chant ; partition retirée ou
// masquée entre-temps ; plus de 60 ouvertures dans la minute. Toute autre route ou erreur garde le rendu habituel (`null`)
final class ScoreFileErrorResponse
{
    private const MESSAGES = [
        403 => 'Ce lien de partition a expiré ou n\'est pas valide : rechargez la page du chant dans Kantica, puis rouvrez la partition.',
        404 => 'Cette partition n\'est plus disponible : elle a été retirée ou masquée.',
        429 => 'Trop de partitions ouvertes en une minute : réessayez dans un instant.',
    ];

    public static function for(HttpException $exception, Request $request): ?Response
    {
        $message = self::MESSAGES[$exception->getStatusCode()] ?? null;

        if ($message === null || !$request->routeIs('scores.file')) {
            return null;
        }

        return new Response($message, $exception->getStatusCode(), [
            ...$exception->getHeaders(),
            'Content-Type'  => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
