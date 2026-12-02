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
            // Livret choisi au-dessus du répertoire (KAN-96) : ses chants seulement, triés par page
            'libretto' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('libretti', 'id'),],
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
            'libretto.integer' => 'Le livret est invalide.',
            'libretto.min'     => 'Le livret est invalide.',
            'libretto.max'     => 'Le livret est invalide.',
            'libretto.exists'  => 'Ce livret n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListSongsDTO
    {
        $categoryId = $this->input('category');
        $librettoId = $this->input('libretto');

        return new ListSongsDTO(
            search: $this->input('search'),
            page: $this->requestedPage(),
            categoryId: $categoryId === null ? null : (int) $categoryId,
            librettoId: $librettoId === null ? null : (int) $librettoId,
        );
    }
}
