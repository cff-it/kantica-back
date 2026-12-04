<?php

namespace App\Http\Requests\Member;

use App\Models\External;
use App\Repositories\ExternalRepository;
use Illuminate\Foundation\Http\FormRequest;

class DeleteExternalRequest extends FormRequest
{
    // L'externe est lu ici (404 s'il n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(ExternalRepository $externals): bool
    {
        $externals->findById((int) $this->route('external'));

        return $this->user()->can('delete', External::class);
    }

    public function rules(): array
    {
        return [];
    }
}
