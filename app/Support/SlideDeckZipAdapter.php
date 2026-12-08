<?php

namespace App\Support;

use PhpOffice\Common\Adapter\Zip\ZipInterface;
use RuntimeException;
use ZipArchive;

/**
 * Archive du PPTX des diapositives (KAN-127, revue de la PR) : chaque image n'y est écrite qu'une fois, sans copie en mémoire.
 *
 * PptMedia écrit les octets d'une image pour chacun de ses dessins, sous une même entrée (SlideImageDrawing), et
 * ZipArchive::addFromString garde une copie de chaque écriture jusqu'à la fermeture de l'archive : deux images de 10 Mo posées
 * sur 16 diapositives dépassaient les 256 Mo de PHP (erreur 500), et 100 Mo d'images posées une fois chacune montaient à
 * 230 Mo. Ici, la première écriture d'une image part dans un fichier temporaire, que l'archive lit à sa fermeture
 * (ZipArchive::addFile, hors de la mémoire de PHP), et les suivantes sont ignorées. Les autres entrées (XML) passent par
 * addFromString, comme avec l'adaptateur de PhpPresentation. Les fichiers temporaires sont retirés à la fermeture, ou à la
 * destruction de l'archive si l'écriture s'est arrêtée avant
 */
final class SlideDeckZipAdapter implements ZipInterface
{
    private const string IMAGE_ENTRY_PREFIX = 'ppt/media/'.SlideImageDrawing::FILENAME_PREFIX;

    private ?ZipArchive $zip = null;

    /** @var array<string, string> fichier temporaire de chaque image, par entrée de l'archive */
    private array $images = [];

    public function open($filename): self
    {
        $zip = new ZipArchive();

        if ($zip->open($filename, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible d\'ouvrir l\'archive du PPTX.');
        }

        $this->zip = $zip;

        return $this;
    }

    public function addFromString(string $localname, string $contents, bool $withCompression = true): self
    {
        $zip = $this->archive();

        if (!str_starts_with($localname, self::IMAGE_ENTRY_PREFIX)) {
            $added = $zip->addFromString($localname, $contents);
        } elseif (isset($this->images[$localname])) {
            // Même entrée, même image, mêmes octets : déjà dans l'archive
            return $this;
        } else {
            $this->images[$localname] = $this->temporaryFile($contents);
            $added = $zip->addFile($this->images[$localname], $localname);
        }

        if ($added === false) {
            throw new RuntimeException("Impossible d'ajouter {$localname} au PPTX.");
        }

        if (!$withCompression) {
            $zip->setCompressionName($localname, ZipArchive::CM_STORE);
        }

        return $this;
    }

    public function close(): self
    {
        $zip = $this->archive();

        try {
            if ($zip->close() === false) {
                throw new RuntimeException('Impossible d\'écrire le PPTX.');
            }
        } finally {
            $this->zip = null;
            $this->removeTemporaryFiles();
        }

        return $this;
    }

    // Écriture arrêtée avant la fermeture : l'archive est abandonnée sans rien écrire, puis ses fichiers temporaires retirés
    public function __destruct()
    {
        $this->zip?->unchangeAll();
        $this->zip = null;
        $this->removeTemporaryFiles();
    }

    private function archive(): ZipArchive
    {
        return $this->zip ?? throw new RuntimeException('L\'archive du PPTX n\'est pas ouverte.');
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kantica-pptx-image-');

        if ($path === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire d\'une image du PPTX.');
        }

        if (file_put_contents($path, $contents) !== strlen($contents)) {
            @unlink($path);

            throw new RuntimeException('Impossible d\'écrire le fichier temporaire d\'une image du PPTX.');
        }

        return $path;
    }

    private function removeTemporaryFiles(): void
    {
        foreach ($this->images as $path) {
            @unlink($path);
        }

        $this->images = [];
    }
}
