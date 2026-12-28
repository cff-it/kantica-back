<?php

namespace App\Http\Resources;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Support\DocumentFileUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un document de la liste. `kind` : `written` (rédigé) ou `imported` (PDF, dans `file` avec son adresse signée) ;
 * `published_at` null : brouillon ; `version` revient avec chaque modification.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'uuid'         => $this->uuid,
            'title'        => $this->title,
            'description'  => $this->description,
            'kind'         => $this->kind->value,
            'category'     => DocumentCategoryResource::make($this->category),
            'event'        => $this->event === null ? null : [
                'uuid'       => $this->event->uuid,
                'name'       => $this->event->name,
                'date_start' => $this->event->date_start->toIso8601String(),
            ],
            'file'         => $this->kind !== DocumentKind::Imported ? null : [
                'name' => $this->file_name,
                'size' => $this->file_size,
                'url'  => DocumentFileUrl::for($this->resource),
            ],
            'version'      => $this->version,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at'   => $this->updated_at->toIso8601String(),
        ];
    }
}
