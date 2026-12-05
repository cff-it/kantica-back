<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\UpdateMassSlideDTO;
use App\Http\Requests\Concerns\ValidatesSlideObjects;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

// Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125) : la liste complète de ses objets (ValidatesSlideObjects)
class UpdateMassSlideRequest extends FormRequest
{
    use ValidatesSlideObjects;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return $this->slideObjectsRules();
    }

    public function messages(): array
    {
        return $this->slideObjectsMessages();
    }

    public function after(): array
    {
        return [$this->slideObjectsFit(),];
    }

    public function toDTO(): UpdateMassSlideDTO
    {
        return new UpdateMassSlideDTO(
            massId: (int) $this->route('mass'),
            slideUuid: (string) $this->route('slide'),
            objects: $this->slideObjects(),
        );
    }
}
