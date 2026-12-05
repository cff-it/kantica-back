<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\PlaceMassSlideDTO;
use App\Http\Requests\Concerns\ValidatesSlidePlace;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

// Diapositive déplacée ou remise de la corbeille (KAN-126) : sa nouvelle place (`after`, ValidatesSlidePlace)
class PlaceMassSlideRequest extends FormRequest
{
    use ValidatesSlidePlace;

    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return $this->slidePlaceRules();
    }

    public function messages(): array
    {
        return $this->slidePlaceMessages();
    }

    public function toDTO(): PlaceMassSlideDTO
    {
        return new PlaceMassSlideDTO(
            massId: (int) $this->route('mass'),
            slideUuid: (string) $this->route('slide'),
            after: $this->slidePlace(),
        );
    }
}
