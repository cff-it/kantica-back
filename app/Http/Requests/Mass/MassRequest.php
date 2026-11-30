<?php

namespace App\Http\Requests\Mass;

use App\DTOs\Mass\MassDTO;
use App\Enums\LiturgicalCycle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Champs d'une messe (KAN-21), communs à la création et à la modification : date, nom liturgique et cycle, tous
// obligatoires. Les notes et la visibilité publique (programme public, KAN-11) ne se saisissent pas ici : ils gardent leur
// valeur (par défaut de la base à la création)
abstract class MassRequest extends FormRequest
{
    // Bornes de la date : une faute de frappe (« 0226 » pour « 2026 ») est refusée plutôt qu'enregistrée
    private const string FIRST_DATE = '2000-01-01';

    private const string LAST_DATE = '2100-12-31';

    public function rules(): array
    {
        return [
            'date'            => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::FIRST_DATE, 'before_or_equal:'.self::LAST_DATE,],
            'liturgical_name' => ['required', 'string', 'max:255',],
            'prayer_cycle'    => ['required', Rule::enum(LiturgicalCycle::class),],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required'            => 'La date est obligatoire.',
            'date.date_format'         => 'La date est invalide.',
            'date.after_or_equal'      => 'La date doit être comprise entre 2000 et 2100.',
            'date.before_or_equal'     => 'La date doit être comprise entre 2000 et 2100.',
            'liturgical_name.required' => 'Le nom liturgique est obligatoire.',
            'liturgical_name.string'   => 'Le nom liturgique est invalide.',
            'liturgical_name.max'      => 'Le nom liturgique ne doit pas dépasser 255 caractères.',
            'prayer_cycle.required'    => 'Le cycle est obligatoire.',
            'prayer_cycle.enum'        => 'Le cycle doit être A, B ou C.',
        ];
    }

    public function toDTO(): MassDTO
    {
        return new MassDTO(
            date: CarbonImmutable::createFromFormat('!Y-m-d', $this->input('date')),
            liturgicalName: $this->input('liturgical_name'),
            cycle: LiturgicalCycle::from($this->input('prayer_cycle')),
        );
    }
}
