<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\ListSongsDTO;
use App\Http\Requests\Concerns\ValidatesPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSongsRequest extends FormRequest
{
    use ValidatesPage;

    // L'accès (tout compte validé qui a un rôle) est contrôlé par la Policy sur la route
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100',],
            // Filtre par thème liturgique (KAN-23, pastilles du répertoire) : les cantiques qui ont ce thème, parmi d'autres
            'theme'  => ['nullable', 'integer', Rule::exists('song_themes', 'id'),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'search.max'    => 'La recherche ne doit pas dépasser 100 caractères.',
            'theme.integer' => 'Le thème liturgique est invalide.',
            'theme.exists'  => 'Ce thème liturgique n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListSongsDTO
    {
        $themeId = $this->input('theme');

        return new ListSongsDTO(
            search: $this->input('search'),
            page: $this->requestedPage(),
            themeId: $themeId === null ? null : (int) $themeId,
        );
    }
}
