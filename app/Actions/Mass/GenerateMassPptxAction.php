<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\GeneratedFileDTO;
use App\DTOs\Mass\MassProgramDTO;
use App\Support\MassSlideDeck;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpPresentation\IOFactory;
use RuntimeException;

/**
 * PPTX d'une messe (KAN-19, US-19) : une diapositive par section cochée, dans l'ordre du programme (BuildMassProgramAction,
 * le même que la prévisualisation), au gabarit de la maquette (MassSlideDeck). Ouvert à tout membre validé
 * (MassPolicy::view, sur la route). Le fichier est produit en mémoire (fichier temporaire supprimé aussitôt lu) et se
 * nomme d'après la date et le nom liturgique : `2026-11-29-1er-dimanche-de-l-avent.pptx`.
 *
 * Une messe sans aucune diapositive (aucun cantique, ou aucune section cochée) donne un 422 plutôt qu'un fichier vide. Un
 * fichier temporaire impossible à créer ou à relire est une erreur (500), jamais un PPTX vide (revue de la PR).
 */
readonly class GenerateMassPptxAction
{
    public const string MIME_TYPE = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public function __construct(private BuildMassProgramAction $buildProgram) {}

    public function __invoke(int $massId): GeneratedFileDTO
    {
        $program = ($this->buildProgram)($massId);

        if ($program->slides === []) {
            throw ValidationException::withMessages([
                'mass' => 'Rien à projeter : choisissez un chant et une strophe à chanter, ou cochez « Projeter » sur une annonce ou une prière.',
            ]);
        }

        $path = tempnam(sys_get_temp_dir(), 'kantica-pptx-');

        if ($path === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire du PPTX.');
        }

        try {
            IOFactory::createWriter(MassSlideDeck::build($program), 'PowerPoint2007')->save($path);
            $content = file_get_contents($path);
        } finally {
            @unlink($path);
        }

        if ($content === false || $content === '') {
            throw new RuntimeException('Impossible de relire le PPTX généré.');
        }

        return new GeneratedFileDTO($this->filename($program), self::MIME_TYPE, $content);
    }

    // « 2026-11-29-1er-dimanche-de-l-avent.pptx » : l'apostrophe sépare deux mots, comme une espace
    private function filename(MassProgramDTO $program): string
    {
        $mass = $program->mass;
        $name = Str::slug(str_replace(["'", '’',], ' ', $mass->liturgical_name ?? ''));

        return $mass->date->toDateString().($name === '' ? '' : '-'.$name).'.pptx';
    }
}
