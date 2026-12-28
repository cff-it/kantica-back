<?php

namespace App\Repositories;

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentRepository
{
    // Colonnes de la liste : jamais le contenu, lu sur la page du document
    private const array LIST_COLUMNS = [
        'id', 'uuid', 'title', 'description', 'kind', 'document_category_id', 'event_id', 'file_path', 'file_name', 'file_size',
        'version', 'published_at', 'created_at', 'updated_at',
    ];

    // Identifiant du document de cet UUID (`Route::bind`, AppServiceProvider)
    public function idForUuid(string $uuid): ?int
    {
        if (!Str::isUuid($uuid)) {
            return null;
        }

        $id = Document::query()->where('uuid', Str::lower($uuid))->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Tous les documents (quelques dizaines), par titre sans casse ni accents ; ceux d'un événement avec `$eventUuid`.
     *
     * @return Collection<int, Document>
     */
    public function list(bool $withDrafts, ?string $eventUuid = null): Collection
    {
        return Document::query()
            ->select(self::LIST_COLUMNS)
            ->with(['category', 'event',])
            ->when(!$withDrafts, fn ($documents) => $documents->whereNotNull('published_at'))
            ->when($eventUuid !== null, fn ($documents) => $documents->whereRelation('event', 'uuid', Str::lower((string) $eventUuid)))
            ->get()
            ->sortBy(fn (Document $document) => Str::ascii(Str::lower($document->title)), SORT_NATURAL)
            ->values();
    }

    // Un brouillon n'existe pas pour qui ne gère pas la documentation : 404
    public function find(int $id, bool $withDrafts): Document
    {
        return Document::query()
            ->with(['category', 'event',])
            ->when(!$withDrafts, fn ($documents) => $documents->whereNotNull('published_at'))
            ->findOrFail($id);
    }

    public function findForUpdate(int $id): Document
    {
        return Document::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): Document
    {
        return Document::create($data);
    }

    public function update(Document $document, array $data): Document
    {
        $document->update($data);

        return $document;
    }

    public function delete(Document $document): void
    {
        $document->delete();
    }

    // Rangé sous un nom aléatoire
    public function storeFile(UploadedFile $file): string
    {
        return (string) $file->store('documents', $this->disk());
    }

    public function fileExists(Document $document): bool
    {
        return $document->file_path !== null && Storage::disk($this->disk())->exists($document->file_path);
    }

    // Affiché dans l'onglet, avec les mêmes en-têtes qu'une partition (SongScoreRepository::response)
    public function fileResponse(Document $document): StreamedResponse
    {
        return Storage::disk($this->disk())->response(
            (string) $document->file_path,
            $document->file_name,
            [
                'Content-Type'           => 'application/pdf',
                'Cache-Control'          => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    // Un échec ne bloque pas le retrait, déjà validé : il est journalisé
    public function deleteFile(?string $path): void
    {
        if ($path !== null && !Storage::disk($this->disk())->delete($path)) {
            Log::warning('Documentation : fichier non supprimé du disque.', ['disk' => $this->disk(), 'path' => $path,]);
        }
    }

    private function disk(): string
    {
        return (string) config('kantica.documents.disk');
    }
}
