<?php

namespace App\Actions\Document;

use App\Enums\DocumentKind;
use App\Repositories\DocumentRepository;
use App\Services\DocumentFilingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

// « Remplacer le PDF » d'un document importé. Le nouveau fichier est rangé avant la transaction (retiré si elle échoue),
// l'ancien part une fois le remplacement validé
readonly class ReplaceDocumentFileAction
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentFilingService $filing,
    ) {}

    public function __invoke(int $id, UploadedFile $file, string $name, int $version, int $userId): void
    {
        $path = $this->documents->storeFile($file);

        try {
            DB::transaction(function () use ($id, $file, $name, $version, $userId, $path): void {
                $document = $this->documents->findForUpdate($id);

                if ($document->kind !== DocumentKind::Imported) {
                    throw ValidationException::withMessages(['file' => ['Un document rédigé dans Kantica n\'a pas de PDF à remplacer.',],]);
                }

                $this->filing->ensureCurrent($document, $version);
                $previous = $document->file_path;
                $this->documents->update($document, [
                    'file_path'  => $path,
                    'file_name'  => $name,
                    'file_size'  => (int) $file->getSize(),
                    'version'    => $document->version + 1,
                    'updated_by' => $userId,
                ]);

                DB::afterCommit(fn () => $this->documents->deleteFile($previous));
            });
        } catch (Throwable $exception) {
            $this->documents->deleteFile($path);

            throw $exception;
        }
    }
}
