<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\AssignSongToMassPartDTO;
use App\Models\Mass;
use Illuminate\Foundation\Http\FormRequest;

class AssignSongToMassPartRequest extends FormRequest
{
    // Comme les identifiants des routes (18 chiffres) : au-delà, la comparaison avec la colonne `bigint` de `exists` finirait
    // en erreur 500 sous PostgreSQL (revue de la PR)
    private const int MAX_ID = 999_999_999_999_999_999;

    // Composition ouverte aux trois rôles (MassPolicy::update) : contrôlée par la route, puis ici, avec la classe
    public function authorize(): bool
    {
        return $this->user()->can('update', Mass::class);
    }

    public function rules(): array
    {
        return [
            'song_id' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ID, 'exists:songs,id',],
        ];
    }

    public function messages(): array
    {
        return [
            'song_id.required' => 'Choisissez un cantique.',
            'song_id.integer'  => 'Le cantique est invalide.',
            'song_id.min'      => 'Ce cantique n\'existe pas.',
            'song_id.max'      => 'Ce cantique n\'existe pas.',
            'song_id.exists'   => 'Ce cantique n\'existe pas.',
        ];
    }

    public function toDTO(): AssignSongToMassPartDTO
    {
        return new AssignSongToMassPartDTO(
            massId: (int) $this->route('mass'),
            partId: (int) $this->route('part'),
            songId: $this->integer('song_id'),
        );
    }
}
