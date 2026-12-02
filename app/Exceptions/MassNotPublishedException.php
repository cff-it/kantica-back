<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Programme d'une messe encore en brouillon, ouvert sans connexion (KAN-105) : un 404, comme une messe inconnue, avec un
// code qui permet à la page publique de dire « Ce programme n'est pas encore publié » plutôt que « introuvable ». Rien de la
// messe n'est renvoyé
class MassNotPublishedException extends NotFoundHttpException
{
    public const string CODE = 'MASS_NOT_PUBLISHED';

    public function __construct()
    {
        parent::__construct('Ce programme n\'est pas encore publié.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => self::CODE,], 404);
    }
}
