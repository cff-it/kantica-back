<?php

namespace App\Support;

use PhpOffice\PhpPresentation\Shape\Drawing\File;

/**
 * Dessin d'une image dans le PPTX (KAN-127), un par objet image. Rien n'est lu sur le disque : octets, type et extension
 * viennent de l'image (SlideImageFile), lue une fois pour tous ses dessins. Le nom de son entrée dans l'archive ne dépend que
 * de l'UUID de l'image : PptMedia l'écrit pour chaque dessin, chaque écriture remplace la précédente (`addFromString`), et une
 * image posée sur plusieurs diapositives n'est embarquée qu'une fois
 */
final class SlideImageDrawing extends File
{
    public function __construct(private readonly SlideImageFile $file)
    {
        parent::__construct();
    }

    public function getContents(): string
    {
        return $this->file->contents;
    }

    public function getExtension(): string
    {
        return $this->file->extension();
    }

    public function getMimeType(): string
    {
        return $this->file->mime;
    }

    public function getIndexedFilename(): string
    {
        return 'kantica-image-'.$this->file->uuid.'.'.$this->getExtension();
    }
}
