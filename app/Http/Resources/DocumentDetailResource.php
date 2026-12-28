<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;

/**
 * Page d'un document : la ligne de la liste, son contenu (`content`, JSON de l'éditeur ; null pour un PDF importé ou une page
 * vide) et ce que le compte connecté peut faire.
 *
 * @mixin Document
 */
class DocumentDetailResource extends DocumentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'content' => $this->content,
            'can'     => ['update' => $request->user()?->can('manage', Document::class) ?? false,],
        ];
    }
}
