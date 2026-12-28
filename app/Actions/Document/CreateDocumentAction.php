<?php

namespace App\Actions\Document;

use App\DTOs\Document\CreateDocumentDTO;
use App\Enums\DocumentKind;
use App\Models\Document;
use App\Repositories\DocumentRepository;
use App\Services\DocumentFilingService;
use Illuminate\Support\Facades\DB;
use Throwable;

// Nouveau document, toujours en brouillon. Le fichier d'un PDF importé est rangé avant la transaction, et retiré si la ligne
// n'est pas écrite (comme une partition)
readonly class CreateDocumentAction
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentFilingService $filing,
    ) {}

    public function __invoke(CreateDocumentDTO $dto): Document
    {
        $path = $dto->file === null ? null : $this->documents->storeFile($dto->file);

        try {
            return DB::transaction(fn () => $this->documents->create([
                ...$this->filing->attributes($dto->info),
                'kind'       => $dto->file === null ? DocumentKind::Written : DocumentKind::Imported,
                'content'    => $dto->content,
                'file_path'  => $path,
                'file_name'  => $dto->fileName,
                'file_size'  => $dto->file?->getSize(),
                'version'    => 1,
                'created_by' => $dto->userId,
                'updated_by' => $dto->userId,
            ]));
        } catch (Throwable $exception) {
            $this->documents->deleteFile($path);

            throw $exception;
        }
    }
}
