<?php

namespace App\Http\Requests\Mass;

use App\Enums\MassStatus;
use App\Repositories\MassRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Changement de statut d'un programme (KAN-110) : « draft » (brouillon) ou « ready » (prêt). « Terminé » ne se choisit pas :
// un programme prêt le devient le lendemain de la messe
class UpdateMassStatusRequest extends FormRequest
{
    // La messe est lue ici, avant la validation, comme pour sa modification : une messe inconnue donne un 404 même quand le
    // statut est invalide. Le rôle est déjà contrôlé avec la classe par la route (403 avant tout 404)
    public function authorize(MassRepository $masses): bool
    {
        return $this->user()->can('update', $masses->findById((int) $this->route('mass')));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(MassStatus::settable()),],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Le statut est obligatoire.',
            'status.string'   => 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',
            'status.in'       => 'Le statut doit être « draft » (brouillon) ou « ready » (prêt).',
        ];
    }

    public function status(): MassStatus
    {
        return MassStatus::from($this->validated('status'));
    }
}
