<?php

namespace App\Http\Requests\Song;

use App\Repositories\SongRepository;
use Illuminate\Foundation\Http\FormRequest;

// Retrait d'une partition (KAN-100, droit « déposer des partitions » depuis KAN-114) : la ligne et le fichier
class DeleteSongScoreRequest extends FormRequest
{
    public function authorize(SongRepository $songs): bool
    {
        return $this->user()->can('manageScores', $songs->findById((int) $this->route('song')));
    }

    public function rules(): array
    {
        return [];
    }
}
