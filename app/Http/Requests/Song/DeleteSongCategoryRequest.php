<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongCategoryRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteSongCategoryRequest extends FormRequest
{
    // La catégorie est lue ici (404 si elle n'existe pas) ; le rôle est déjà contrôlé avec la classe par la route (403
    // avant tout 404)
    public function authorize(SongCategoryRepository $categories): bool
    {
        return $this->user()->can('delete', $categories->findById((int) $this->route('category')));
    }

    public function rules(): array
    {
        return [];
    }
}
