<?php

namespace App\Services;

use App\DTOs\Document\DocumentInfoDTO;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Repositories\DocumentCategoryRepository;
use App\Repositories\EventRepository;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

// Règles communes à l'ajout et aux modifications d'un document
class DocumentFilingService
{
    public function __construct(
        private readonly DocumentCategoryRepository $categories,
        private readonly EventRepository $events,
    ) {}

    /**
     * Colonnes des informations d'un document, à appeler dans la transaction qui les enregistre (catégorie verrouillée en
     * lecture). Seul un document « Événementiel » se lie à un événement.
     *
     * @return array{title: string, description: string|null, document_category_id: int, event_id: int|null}
     */
    public function attributes(DocumentInfoDTO $info): array
    {
        $category = $this->categories->lockForDocument($info->categoryId);

        if ($category === null) {
            throw ValidationException::withMessages(['document_category_id' => ['Cette catégorie n\'existe plus.',],]);
        }

        if ($info->eventUuid !== null && $category->code !== DocumentCategory::EVENT_CODE) {
            throw ValidationException::withMessages([
                'event_uuid' => ['Seul un document de la catégorie des événements peut être lié à un événement.',],
            ]);
        }

        $eventId = $info->eventUuid === null ? null : $this->events->idForUuid($info->eventUuid);

        // Supprimé depuis la validation de la requête : l'enregistrer sans événement le ferait sans le dire
        if ($info->eventUuid !== null && $eventId === null) {
            throw ValidationException::withMessages(['event_uuid' => ['Cet événement n\'existe plus.',],]);
        }

        return [
            'title'                => $info->title,
            'description'          => $info->description,
            'document_category_id' => $category->id,
            'event_id'             => $eventId,
        ];
    }

    // Deux personnes ont ouvert le même document : la seconde n'écrase pas ce que la première a enregistré (409)
    public function ensureCurrent(Document $document, int $version): void
    {
        if ($document->version !== $version) {
            throw new ConflictHttpException('Ce document a été modifié entre-temps : rechargez-le avant de reprendre vos modifications.');
        }
    }
}
