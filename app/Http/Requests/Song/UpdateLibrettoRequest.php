<?php

namespace App\Http\Requests\Song;

use App\Repositories\LibrettoRepository;

class UpdateLibrettoRequest extends LibrettoRequest
{
    // Le livret est lu ici, avant la validation, comme dans UpdateSongCategoryRequest : un livret inconnu donne un 404 même
    // quand les champs sont invalides. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(LibrettoRepository $libretti): bool
    {
        return $this->user()->can('update', $libretti->findById((int) $this->route('libretto')));
    }

    // Le livret garde son propre nom, éventuellement avec une autre casse (« livret bleu » corrigé en « Livret bleu »)
    protected function librettoIdToIgnore(): ?int
    {
        return (int) $this->route('libretto');
    }
}
