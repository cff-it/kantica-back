<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongRepository;
use Illuminate\Foundation\Http\FormRequest;

// Masquer ou montrer une partition (KAN-100) : `is_masked`. Une partition masquée n'est montrée qu'aux comptes qui ont le droit
// « déposer des partitions » (KAN-114)
class UpdateSongScoreRequest extends FormRequest
{
    public function authorize(SongRepository $songs): bool
    {
        return $this->user()->can('manageScores', $songs->findById((int) $this->route('song')));
    }

    public function rules(): array
    {
        return [
            'is_masked' => ['required', 'boolean',],
        ];
    }

    public function messages(): array
    {
        return [
            'is_masked.required' => 'Indiquez si la partition est masquée.',
            'is_masked.boolean'  => 'Indiquez si la partition est masquée.',
        ];
    }
}
