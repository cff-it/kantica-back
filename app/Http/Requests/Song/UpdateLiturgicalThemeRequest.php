<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\UpdateLiturgicalThemeDTO;
use App\Repositories\SongThemeRepository;

class UpdateLiturgicalThemeRequest extends LiturgicalThemeRequest
{
    // Le thème est lu ici, avant la validation, comme dans UpdateSongRequest : un thème inconnu donne un 404 même quand les
    // champs sont invalides. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(SongThemeRepository $themes): bool
    {
        return $this->user()->can('update', $themes->findById((int) $this->route('theme')));
    }

    // Le thème garde son propre nom, éventuellement avec une autre casse (« noël » corrigé en « Noël »)
    protected function themeIdToIgnore(): ?int
    {
        return (int) $this->route('theme');
    }

    public function toDTO(): UpdateLiturgicalThemeDTO
    {
        return new UpdateLiturgicalThemeDTO(
            id: (int) $this->route('theme'),
            name: $this->input('name'),
            color: $this->color(),
        );
    }
}
