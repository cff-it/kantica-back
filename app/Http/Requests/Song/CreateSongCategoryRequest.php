<?php

namespace App\Http\Requests\Song;

use App\Models\SongCategory;

class CreateSongCategoryRequest extends SongCategoryRequest
{
    // Second contrôle du rôle (admin), après celui de la route : défense en profondeur, comme CreateSongRequest
    public function authorize(): bool
    {
        return $this->user()->can('create', SongCategory::class);
    }

    protected function categoryIdToIgnore(): ?int
    {
        return null;
    }
}
