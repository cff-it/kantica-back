<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\ListOwnAttendanceHistoryDTO;
use App\Http\Requests\Concerns\ValidatesPage;
use Illuminate\Foundation\Http\FormRequest;

// Historique de présence (KAN-22) : celui du compte connecté, aucun identifiant de membre dans l'adresse ; seule la page
// se choisit
class ListOwnAttendanceHistoryRequest extends FormRequest
{
    use ValidatesPage;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['page' => $this->pageRules(),];
    }

    public function messages(): array
    {
        return $this->pageMessages();
    }

    public function toDTO(): ListOwnAttendanceHistoryDTO
    {
        return new ListOwnAttendanceHistoryDTO(
            userId: $this->user()->id,
            page: $this->requestedPage(),
        );
    }
}
