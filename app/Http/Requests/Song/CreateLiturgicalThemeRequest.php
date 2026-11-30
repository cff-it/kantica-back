<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\CreateLiturgicalThemeDTO;
use App\Models\SongTheme;

class CreateLiturgicalThemeRequest extends LiturgicalThemeRequest
{
    // Second contrôle du rôle (admin), après celui de la route : défense en profondeur, comme CreateSongRequest
    public function authorize(): bool
    {
        return $this->user()->can('create', SongTheme::class);
    }

    protected function themeIdToIgnore(): ?int
    {
        return null;
    }

    public function toDTO(): CreateLiturgicalThemeDTO
    {
        return new CreateLiturgicalThemeDTO(
            name: $this->input('name'),
            color: $this->color(),
        );
    }
}
