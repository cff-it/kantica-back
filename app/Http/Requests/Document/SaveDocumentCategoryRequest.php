<?php

namespace App\Http\Requests\Document;

use App\DTOs\Document\DocumentCategoryDTO;
use App\Repositories\DocumentCategoryRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

// Ajout ou renommage d'une catégorie de documents : `name`, 50 caractères au plus, unique sans casse ni accents
class SaveDocumentCategoryRequest extends FormRequest
{
    // La catégorie renommée est lue ici (404 même quand le nom est invalide) ; le droit est déjà contrôlé par la route
    public function authorize(DocumentCategoryRepository $categories): bool
    {
        if ($this->categoryId() !== null) {
            $categories->find($this->categoryId());
        }

        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:50', $this->uniqueNameRule(),],];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de la catégorie est obligatoire.',
            'name.string'   => 'Le nom de la catégorie doit être un texte.',
            'name.max'      => 'Le nom de la catégorie ne peut pas dépasser 50 caractères.',
        ];
    }

    public function toDTO(): DocumentCategoryDTO
    {
        return new DocumentCategoryDTO(id: $this->categoryId(), name: $this->validated('name'));
    }

    private function categoryId(): ?int
    {
        $category = $this->route('category');

        return $category === null ? null : (int) $category;
    }

    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(DocumentCategoryRepository::class)->isNameTaken($value, $this->categoryId())) {
                $fail('Cette catégorie existe déjà.');
            }
        };
    }
}
