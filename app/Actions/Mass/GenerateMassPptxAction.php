<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\GeneratedFileDTO;
use App\DTOs\Mass\MassSlideStateDTO;
use App\Models\Mass;
use App\Repositories\MassRepository;
use App\Services\MassSlideImageService;
use App\Services\MassSlideService;
use App\Support\MassSlideDeck;
use App\Support\SlideDeckZipAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpPresentation\Writer\PowerPoint2007;
use RuntimeException;

/**
 * PPTX d'une messe (KAN-19, US-19) : ses diapositives enregistrées (KAN-124), d'abord mises à jour d'après la messe comme à
 * l'ouverture de leur écran, puis dessinées telles quelles (MassSlideDeck, KAN-128). Une messe sans diapositive enregistrée
 * les reçoit à ce moment (générées puis enregistrées) : son fichier est celui d'avant KAN-128.
 * Ouvert à tout membre validé (MassPolicy::view, sur la route). Le fichier est produit en mémoire (fichier temporaire
 * supprimé aussitôt lu) et se nomme d'après la date et le nom liturgique : `2026-11-29-1er-dimanche-de-l-avent.pptx`.
 *
 * Rien à projeter (aucun chant ni texte coché, ou toutes les diapositives supprimées) : un 422 qui dit pourquoi, plutôt qu'un
 * fichier vide. Un fichier temporaire impossible à créer ou à relire est une erreur (500), jamais un PPTX vide.
 *
 * Images (KAN-127) : celles que citent les diapositives sont lues avec elles (messe verrouillée), leurs fichiers ensuite, verrou
 * rendu ; plus de 100 Mo d'images, un 422 (MassSlideImageService::files). Chacune n'est écrite qu'une fois dans l'archive,
 * sans copie en mémoire, même posée sur plusieurs diapositives (SlideDeckZipAdapter), et elles sont relâchées dès le fichier
 * écrit, avant qu'il soit relu : la mémoire ne les porte jamais deux fois.
 */
readonly class GenerateMassPptxAction
{
    public const string MIME_TYPE = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public function __construct(
        private MassSlideService $slides,
        private MassRepository $masses,
        private BuildMassProgramAction $buildProgram,
        private MassSlideImageService $images,
    ) {}

    public function __invoke(int $massId): GeneratedFileDTO
    {
        // La mise à jour verrouille la messe le temps de l'enregistrement ; le fichier se fait ensuite, verrou rendu
        [$slides, $mass, $images] = DB::transaction(function () use ($massId): array {
            $slides = array_map(fn (MassSlideStateDTO $state) => $state->slide, $this->slides->synchronize($massId)->states);

            return [$slides, $this->masses->findById($massId), $this->images->ofDeck($massId, $slides),];
        });

        if ($slides === []) {
            throw ValidationException::withMessages(['mass' => $this->nothingToProject($massId),]);
        }

        $files = $this->images->files($images);

        $path = tempnam(sys_get_temp_dir(), 'kantica-pptx-');

        if ($path === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire du PPTX.');
        }

        try {
            (new PowerPoint2007(MassSlideDeck::build($mass->liturgical_name, $slides, $files)))
                ->setZipAdapter(new SlideDeckZipAdapter())
                ->save($path);
            // La présentation se référence elle-même (diapositives et document) : sans ramasse-miettes, ses images resteraient en
            // mémoire pendant la relecture du fichier
            unset($files);
            gc_collect_cycles();
            $content = file_get_contents($path);
        } finally {
            @unlink($path);
        }

        if ($content === false || $content === '') {
            throw new RuntimeException('Impossible de relire le PPTX généré.');
        }

        return new GeneratedFileDTO($this->filename($mass), self::MIME_TYPE, $content);
    }

    // Une messe dont le programme a des diapositives n'en a plus aucune que si on les a toutes supprimées
    private function nothingToProject(int $massId): string
    {
        if (($this->buildProgram)($massId)->slides === []) {
            return 'Rien à projeter : choisissez un chant et une strophe à chanter, ou cochez « Projeter » sur une annonce ou une prière.';
        }

        return 'Rien à projeter : toutes les diapositives ont été supprimées. Pour les refaire d\'après la messe, choisissez « Réinitialiser les diapositives » dans l\'écran « Diapositives ».';
    }

    // « 2026-11-29-1er-dimanche-de-l-avent.pptx » : l'apostrophe sépare deux mots, comme une espace
    private function filename(Mass $mass): string
    {
        $name = Str::slug(str_replace(["'", '’',], ' ', $mass->liturgical_name ?? ''));

        return $mass->date->toDateString().($name === '' ? '' : '-'.$name).'.pptx';
    }
}
