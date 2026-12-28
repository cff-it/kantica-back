<?php

namespace App\Http\Controllers;

use App\Actions\Document\CreateDocumentAction;
use App\Actions\Document\DeleteDocumentAction;
use App\Actions\Document\ExportDocumentPdfAction;
use App\Actions\Document\ListDocumentsAction;
use App\Actions\Document\OpenDocumentFileAction;
use App\Actions\Document\ReplaceDocumentFileAction;
use App\Actions\Document\SetDocumentPublicationAction;
use App\Actions\Document\ShowDocumentAction;
use App\Actions\Document\UpdateDocumentContentAction;
use App\Actions\Document\UpdateDocumentInfoAction;
use App\Http\Requests\Document\CreateDocumentRequest;
use App\Http\Requests\Document\ListDocumentsRequest;
use App\Http\Requests\Document\ReplaceDocumentFileRequest;
use App\Http\Requests\Document\SetDocumentPublicationRequest;
use App\Http\Requests\Document\UpdateDocumentContentRequest;
use App\Http\Requests\Document\UpdateDocumentInfoRequest;
use App\Http\Resources\DocumentDetailResource;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Menu « Documentation ». `{document}` est l'UUID du document, traduit en identifiant avant le contrôleur (`Route::bind`,
// AppServiceProvider) : 0 pour un UUID inconnu, donc 404. Chaque modification répond la page du document à jour
class DocumentController extends Controller
{
    public function index(ListDocumentsRequest $request, ListDocumentsAction $action): AnonymousResourceCollection
    {
        return DocumentResource::collection($action($this->seesDrafts($request), $request->validated('event')));
    }

    public function show(Request $request, int $document, ShowDocumentAction $action): DocumentDetailResource
    {
        return DocumentDetailResource::make($action($document, $this->seesDrafts($request)));
    }

    public function store(CreateDocumentRequest $request, CreateDocumentAction $create, ShowDocumentAction $show): JsonResponse
    {
        $document = $create($request->toDTO());

        return DocumentDetailResource::make($show($document->id, true))->response()->setStatusCode(201);
    }

    public function update(
        UpdateDocumentInfoRequest $request,
        int $document,
        UpdateDocumentInfoAction $update,
        ShowDocumentAction $show,
    ): DocumentDetailResource {
        $update($document, $request->toDTO(), $request->integer('version'), (int) $request->user()->id);

        return DocumentDetailResource::make($show($document, true));
    }

    public function updateContent(
        UpdateDocumentContentRequest $request,
        int $document,
        UpdateDocumentContentAction $update,
        ShowDocumentAction $show,
    ): DocumentDetailResource {
        $update($document, $request->documentContent(), $request->integer('version'), (int) $request->user()->id);

        return DocumentDetailResource::make($show($document, true));
    }

    public function replaceFile(
        ReplaceDocumentFileRequest $request,
        int $document,
        ReplaceDocumentFileAction $replace,
        ShowDocumentAction $show,
    ): DocumentDetailResource {
        $replace(
            $document,
            $request->document(),
            $request->documentName(),
            $request->integer('version'),
            (int) $request->user()->id,
        );

        return DocumentDetailResource::make($show($document, true));
    }

    public function publish(
        SetDocumentPublicationRequest $request,
        int $document,
        SetDocumentPublicationAction $publish,
        ShowDocumentAction $show,
    ): DocumentDetailResource {
        $publish($document, $request->boolean('published'), $request->integer('version'));

        return DocumentDetailResource::make($show($document, true));
    }

    public function destroy(int $document, DeleteDocumentAction $action): JsonResponse
    {
        $action($document);

        return response()->json(null, 204);
    }

    // PDF d'un document rédigé
    public function pdf(Request $request, int $document, ExportDocumentPdfAction $action): Response
    {
        return $action($document, $this->seesDrafts($request));
    }

    // PDF importé, ouvert dans un nouvel onglet par son adresse signée, sans jeton
    public function file(Request $request, int $document, OpenDocumentFileAction $action): StreamedResponse
    {
        return $action($document, $request->query('draft') === '1');
    }

    private function seesDrafts(Request $request): bool
    {
        return $request->user()?->can('manage', Document::class) ?? false;
    }
}
