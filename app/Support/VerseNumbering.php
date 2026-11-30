<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\SongSection;

// Numéro affiché dans la pastille d'un couplet (fiche du cantique, KAN-25). Le numéro saisi par l'admin l'emporte
// (`number`, KAN-38 : facultatif, jamais recalculé à l'enregistrement) ; sans lui, le couplet suit le précédent (1 pour
// le premier). Un refrain ou un pont n'a pas de pastille (null), même avec un numéro saisi, et n'interrompt pas la suite.
// Exemples : [refrain, couplet, couplet] donne [null, 1, 2] ; [couplet 3, couplet, refrain, couplet] donne [3, 4, null, 5].
// La borne de 999 ne vaut que pour la saisie : un couplet sans numéro après le couplet 999 affiche 1000
final class VerseNumbering
{
    /**
     * @param  iterable<SongSection>  $sections  les sections dans l'ordre du cantique (position)
     * @return list<int|null> un numéro par section, dans le même ordre
     */
    public static function displayNumbers(iterable $sections): array
    {
        $previous = 0;
        $numbers = [];

        foreach ($sections as $section) {
            if ($section->type !== SectionType::Verse) {
                $numbers[] = null;

                continue;
            }

            $previous = $section->number ?? $previous + 1;
            $numbers[] = $previous;
        }

        return $numbers;
    }
}
