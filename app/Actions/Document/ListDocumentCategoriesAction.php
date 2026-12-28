<?php

namespace App\Actions\Document;

use App\Repositories\DocumentCategoryRepository;
use Illuminate\Database\Eloquent\Collection;

readonly class ListDocumentCategoriesAction
{
    public function __construct(private DocumentCategoryRepository $categories) {}

    public function __invoke(): Collection
    {
        return $this->categories->all();
    }
}
