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
            // Filtre par catégorie (KAN-95, pastilles du répertoire) : les chants qui ont cette catégorie, parmi d'autres
            // 18 chiffres au plus, comme les identifiants des routes : au-delà, `exists` comparerait la valeur à une colonne
            // `bigint` (erreur 500 sous PostgreSQL, revue de la PR)
            'category' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('song_categories', 'id'),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'search.max'    => 'La recherche ne doit pas dépasser 100 caractères.',
            'category.integer' => 'La catégorie est invalide.',
            'category.min'     => 'La catégorie est invalide.',
            'category.max'     => 'La catégorie est invalide.',
            'category.exists'  => 'Cette catégorie n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListSongsDTO
    {
        $categoryId = $this->input('category');

        return new ListSongsDTO(
            search: $this->input('search'),
            page: $this->requestedPage(),
            categoryId: $categoryId === null ? null : (int) $categoryId,
        );
    }
}
