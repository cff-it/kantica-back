<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

// L'AELF n'a pas répondu (délai dépassé, erreur, réponse illisible) ou ses appels sont coupés (KAN-109). Rendue en 503, avec
// un code que l'écran reconnaît pour proposer de réessayer
class AelfUnavailableException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'L\'AELF ne répond pas pour l\'instant : réessayez dans un moment.',
            'code'    => 'AELF_UNAVAILABLE',
        ], 503);
    }
}
