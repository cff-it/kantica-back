<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\ListExternalsDTO;
use App\Enums\ExternalType;
use App\Http\Requests\Concerns\ValidatesPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Liste des externes (KAN-115) : `search` (nom ou prénom), `type`, `page`. Le droit est contrôlé par la route
class ListExternalsRequest extends FormRequest
{
    use ValidatesPage;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100',],
            'type'   => ['nullable', Rule::enum(ExternalType::class),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'search.string' => 'La recherche doit être un texte.',
            'search.max'    => 'La recherche ne peut pas dépasser :max caractères.',
            'type.enum'     => 'Le type doit être Famille, Invité ou Musicien.',
            ...$this->pageMessages(),
        ];
    }

    public function toDTO(): ListExternalsDTO
    {
        return new ListExternalsDTO(
            search: $this->validated('search'),
            type: $this->enum('type', ExternalType::class),
            page: $this->requestedPage(),
        );
    }
}
