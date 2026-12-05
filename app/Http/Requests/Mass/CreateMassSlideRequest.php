<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\CreateMassSlideDTO;
use App\Http\Requests\Concerns\ValidatesSlideObjects;
use App\Http\Requests\Concerns\ValidatesSlidePlace;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

// Diapositive ajoutée (KAN-126) : sa place (`after`, ValidatesSlidePlace) et ses objets, mêmes règles que l'éditeur
// (ValidatesSlideObjects) ; aucun pour « Nouvelle diapositive », ceux de la diapositive copiée pour « Dupliquer »
class CreateMassSlideRequest extends FormRequest
{
    use ValidatesSlideObjects;
    use ValidatesSlidePlace;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return [...$this->slidePlaceRules(), ...$this->slideObjectsRules(),];
    }

    public function messages(): array
    {
        return [...$this->slidePlaceMessages(), ...$this->slideObjectsMessages(),];
    }

    public function after(): array
    {
        return [$this->slideObjectsFit(),];
    }

    public function toDTO(): CreateMassSlideDTO
    {
        return new CreateMassSlideDTO(
            massId: (int) $this->route('mass'),
            after: $this->slidePlace(),
            objects: $this->slideObjects(),
        );
    }
}
