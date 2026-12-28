<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Erreur à l'ouverture d'un PDF importé dans un nouvel onglet : un texte simple en français, comme pour une partition
// (ScoreFileErrorResponse). Toute autre route ou erreur garde le rendu habituel (`null`)
final class DocumentFileErrorResponse
{
    private const array MESSAGES = [
        403 => 'Ce lien a expiré ou n\'est pas valide : rechargez la page du document dans Kantica, puis rouvrez le PDF.',
        404 => 'Ce document n\'est plus disponible.',
        429 => 'Trop de documents ouverts en une minute : réessayez dans un instant.',
    ];

    public static function for(HttpException $exception, Request $request): ?Response
    {
        $message = self::MESSAGES[$exception->getStatusCode()] ?? null;

        if ($message === null || !$request->routeIs('documents.file')) {
            return null;
        }

        return new Response($message, $exception->getStatusCode(), [
            ...$exception->getHeaders(),
            'Content-Type'  => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
