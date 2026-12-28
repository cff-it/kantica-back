<?php

namespace App\Http\Requests\Concerns;

use App\DTOs\Document\DocumentInfoDTO;
use Illuminate\Validation\Rule;

/**
 * Informations d'un document, à l'ajout et à la modification : `title` (150 caractères), `description` facultative (500),
 * `document_category_id` et `event_uuid` facultatif. Le lien entre la catégorie et l'événement est contrôlé par
 * DocumentFilingService.
 */
trait ValidatesDocumentInfo
{
    /**
     * @return array<string, mixed>
     */
    protected function infoRules(): array
    {
        return [
            'title'                => ['required', 'string', 'max:150',],
            'description'          => ['nullable', 'string', 'max:500',],
            // 18 chiffres au plus, comme les identifiants des routes : au-delà, `exists` finirait en erreur 500 sous PostgreSQL
            'document_category_id' => [
                'required', 'bail', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('document_categories', 'id'),
            ],
            'event_uuid'           => ['nullable', 'bail', 'string', 'uuid', Rule::exists('events', 'uuid'),],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function infoMessages(): array
    {
        return [
            'title.required'                => 'Le titre du document est obligatoire.',
            'title.string'                  => 'Le titre du document doit être un texte.',
            'title.max'                     => 'Le titre ne peut pas dépasser 150 caractères.',
            'description.string'            => 'La description doit être un texte.',
            'description.max'               => 'La description ne peut pas dépasser 500 caractères.',
            'document_category_id.required' => 'Choisissez la catégorie du document.',
            'document_category_id.*'        => 'Cette catégorie n\'existe pas.',
            'event_uuid.*'                  => 'Cet événement n\'existe pas.',
        ];
    }

    protected function info(): DocumentInfoDTO
    {
        return new DocumentInfoDTO(
            title: $this->validated('title'),
            description: $this->validated('description'),
            categoryId: (int) $this->validated('document_category_id'),
            eventUuid: $this->validated('event_uuid'),
        );
    }
}
