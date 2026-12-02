<?php

namespace App\Http\Requests\Song;

use App\Repositories\LibrettoRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteLibrettoRequest extends FormRequest
{
    // Le livret est lu ici (404 s'il n'existe pas) ; le rôle est déjà contrôlé avec la classe par la route (403 avant tout
    // 404)
    public function authorize(LibrettoRepository $libretti): bool
    {
        return $this->user()->can('delete', $libretti->findById((int) $this->route('libretto')));
    }

    public function rules(): array
    {
        return [];
    }
}
