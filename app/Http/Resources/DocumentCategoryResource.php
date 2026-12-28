<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\DocumentCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Catégorie de documents : `code` vaut `event` pour celle des événements, null sinon. `documents_count` (brouillons compris)
 * n'est donné qu'à qui gère la documentation : il annoncerait les brouillons aux membres.
 *
 * @mixin DocumentCategory
 */
class DocumentCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'code'            => $this->code,
            'documents_count' => $this->when(
                $this->documents_count !== null && ($request->user()?->can('manage', Document::class) ?? false),
                fn () => (int) $this->documents_count,
            ),
        ];
    }
}
