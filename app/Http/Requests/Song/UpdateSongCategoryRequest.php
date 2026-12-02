<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongCategoryRepository;

class UpdateSongCategoryRequest extends SongCategoryRequest
{
    // La catégorie est lue ici, avant la validation, comme dans UpdateSongRequest : une catégorie inconnue donne un 404
    // même quand les champs sont invalides. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(SongCategoryRepository $categories): bool
    {
        return $this->user()->can('update', $categories->findById((int) $this->route('category')));
    }

    // La catégorie garde son propre nom, éventuellement avec une autre casse (« noël » corrigé en « Noël »)
    protected function categoryIdToIgnore(): ?int
    {
        return (int) $this->route('category');
    }
}
