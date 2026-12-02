<?php

namespace App\Http\Resources;

use App\Models\SongSection;
use App\Support\VerseNumbering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'uuid'       => $this->uuid,
            'title'      => $this->title,
            'author'     => $this->author,
            'reference'  => $this->reference,
            'notes'      => $this->notes,
            // Catégories (KAN-95) : `[{id, name, color, family, code}]`, dans l'ordre de l'écran « Catégories »
            'categories' => SongCategoryResource::collection($this->whenLoaded('categories')),
            'sections'   => $this->whenLoaded('sections', fn () => $this->sectionsInOrder()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }

    /**
     * Sections dans l'ordre de saisie. `number` est le numéro saisi (Couplet 1, 2, 3) : null s'il n'y en a pas ; c'est
     * lui que relit le formulaire de modification. `display_number` est le numéro de la pastille de la fiche (KAN-25) :
     * le numéro saisi, sinon la suite du couplet précédent, et null pour un refrain ou un pont (voir VerseNumbering).
     *
     * @return list<array<string, mixed>>
     */
    private function sectionsInOrder(): array
    {
        $sections = $this->sections->values();
        $displayNumbers = VerseNumbering::displayNumbers($sections);

        return $sections->map(fn (SongSection $section, int $index) => [
            'id'             => $section->id,
            'uuid'           => $section->uuid,
            'type'           => $section->type,
            'number'         => $section->number,
            'display_number' => $displayNumbers[$index],
            'text'           => $section->lyrics,
            'position'       => $section->position,
        ])->all();
    }
}
