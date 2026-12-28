<?php

namespace App\Actions\Document;

use App\Enums\DocumentKind;
use App\Repositories\DocumentRepository;
use App\Support\DocumentHtml;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

// « Télécharger le PDF » d'un document rédigé : A4, logo, titre, date de mise à jour et pages numérotées
readonly class ExportDocumentPdfAction
{
    public function __construct(private DocumentRepository $documents) {}

    public function __invoke(int $id, bool $withDrafts): Response
    {
        $document = $this->documents->find($id, $withDrafts);

        if ($document->kind !== DocumentKind::Written) {
            throw ValidationException::withMessages(['document' => ['Ce document est déjà un PDF : ouvrez son fichier.',],]);
        }

        $pdf = Pdf::loadView('exports.document', [
            'document'  => $document,
            'body'      => $document->content === null ? '' : DocumentHtml::render($document->content),
            'updatedAt' => $document->updated_at->copy()->setTimezone(config('kantica.timezone')),
            'logo'      => $this->logo(),
            // Seuls les caractères utilisés sont embarqués : quelques dizaines de Ko au lieu de plus d'un Mo
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        // Le nombre de pages n'est connu qu'une fois le document mis en page
        $pdf->render();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getDomPDF()->getCanvas()->page_text(500, 806, '{PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.42, 0.45, 0.5,]);

        return $pdf->download((Str::slug($document->title) ?: 'document').'.pdf');
    }

    // Dans la page elle-même : dompdf ne lit alors aucun fichier. Sans le logo, le document part quand même
    private function logo(): ?string
    {
        $path = resource_path('images/logo-cff.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
