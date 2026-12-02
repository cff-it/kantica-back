<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\AddMassPartDTO;
use App\Enums\MassElementKind;
use App\Enums\MassReading;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Élément ajouté à une messe (KAN-107) : repris de la structure ou nouveau, toujours copié dans la messe (libellé, type,
// catégorie de l'ordinaire, ce qu'il accepte). Il prend la dernière place ; on le déplace ensuite
class AddMassPartRequest extends FormRequest
{
    // Comme les identifiants des routes (18 chiffres) : au-delà, `exists` finirait en erreur 500 sous PostgreSQL
    private const int MAX_ID = 999_999_999_999_999_999;

    // Modification d'une messe, ouverte aux trois rôles (MassPolicy::update) : contrôlée par la route, puis ici
    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('label'))) {
            $this->merge(['label' => trim($this->input('label')) === '' ? null : trim($this->input('label')),]);
        }
    }

    public function rules(): array
    {
        return [
            'label'       => ['required', 'string', 'max:100',],
            'kind'        => ['required', Rule::enum(MassElementKind::class),],
            'category_id' => [
                'nullable', 'integer', 'min:1', 'max:'.self::MAX_ID,
                Rule::exists('song_categories', 'id')->where('family', 'ordinary'),
            ],
            'allows_song' => ['required', 'boolean',],
            'allows_text' => ['required', 'boolean',],
            // Lecture du jour (KAN-109) : celle de l'élément de la structure repris, ou aucune
            'reading'     => ['nullable', Rule::enum(MassReading::class),],
        ];
    }

    public function messages(): array
    {
        return [
            'label.required'  => 'Le libellé est obligatoire.',
            'label.string'    => 'Le libellé est invalide.',
            'label.max'       => 'Le libellé ne peut pas dépasser 100 caractères.',
            'kind.required'   => 'Le type est obligatoire.',
            'kind.enum'       => 'Le type doit être chant, lecture, prière, annonce, antienne ou autre.',
            'category_id.*'   => 'Cette catégorie n\'existe pas dans l\'ordinaire de la liturgie.',
            'allows_song.*'   => '« Avec un chant » est invalide.',
            'allows_text.*'   => '« Avec un texte » est invalide.',
            'reading.enum'    => 'La lecture doit être la 1re lecture, le psaume, la 2e lecture, l\'acclamation ou l\'Évangile.',
        ];
    }

    // Comme la structure : un chant accepte toujours un chant, un autre élément toujours un texte ; la catégorie n'est gardée
    // que pour un élément qui accepte un chant
    public function toDTO(): AddMassPartDTO
    {
        $kind = MassElementKind::from($this->input('kind'));
        $allowsSong = $kind->alwaysAcceptsSong() || $this->boolean('allows_song');
        $reading = $this->filled('reading') ? MassReading::from($this->input('reading')) : null;

        return new AddMassPartDTO(
            massId: (int) $this->route('mass'),
            label: $this->input('label'),
            kind: $kind,
            categoryId: $allowsSong && $this->filled('category_id') ? $this->integer('category_id') : null,
            allowsSong: $allowsSong,
            allowsText: $kind->alwaysAcceptsText() || $this->boolean('allows_text') || $reading !== null,
            reading: $reading,
        );
    }
}
