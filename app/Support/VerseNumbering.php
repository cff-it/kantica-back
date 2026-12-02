<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\SongSection;

// Numéro affiché d'une strophe (fiche du chant, KAN-25 ; étendu aux refrains par KAN-97). Le numéro saisi par l'admin
// l'emporte toujours (`number`, KAN-38 : facultatif, jamais recalculé à l'enregistrement, conservé quand la strophe est
// déplacée) ; sans lui :
// - un couplet suit le couplet précédent (1 pour le premier) ;
// - un refrain suit le refrain précédent, mais seulement quand le chant en a plusieurs : un refrain unique n'a pas de
//   numéro (« Refrain ») ;
// - une strophe « autre » n'a que son numéro saisi.
// Couplets et refrains ont chacun leur suite, sans s'interrompre l'une l'autre. Exemples : [refrain, couplet, couplet]
// donne [null, 1, 2] ; [couplet 3, couplet, refrain, couplet] donne [3, 4, null, 5] ; [refrain, couplet, refrain]
// donne [1, 1, 2]. La borne de 999 ne vaut que pour la saisie : un couplet sans numéro après le couplet 999 affiche 1000
final class VerseNumbering
{
    /**
     * @param  iterable<SongSection>  $sections  les strophes dans l'ordre du chant (position)
     * @return list<int|null> un numéro par strophe, dans le même ordre
     */
    public static function displayNumbers(iterable $sections): array
    {
        $sections = is_array($sections) ? array_values($sections) : iterator_to_array($sections, false);
        $severalChoruses = count(array_filter(
            $sections,
            fn (SongSection $section) => $section->type === SectionType::Chorus,
        )) > 1;
        $previousVerse = 0;
        $previousChorus = 0;
        $numbers = [];

        foreach ($sections as $section) {
            if ($section->type === SectionType::Verse) {
                $previousVerse = $section->number ?? $previousVerse + 1;
                $numbers[] = $previousVerse;

                continue;
            }

            if ($section->type === SectionType::Chorus && ($section->number !== null || $severalChoruses)) {
                $previousChorus = $section->number ?? $previousChorus + 1;
                $numbers[] = $previousChorus;

                continue;
            }

            $numbers[] = $section->type === SectionType::Other ? $section->number : null;
        }

        return $numbers;
    }
}
