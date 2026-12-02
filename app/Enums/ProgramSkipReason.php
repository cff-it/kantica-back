<?php

namespace App\Enums;

// Pourquoi un élément de la messe n'a pas de diapositive (KAN-112, aperçu du programme) : aucun chant choisi ; un chant sans
// strophe cochée ; une lecture (jamais projetée) ; une annonce, une prière ou une antienne non cochée « Projeter », ou cochée
// sans texte ; un psaume sans chant ni refrain ; un autre élément, qui ne se projette pas
enum ProgramSkipReason: string
{
    case NoSong = 'no_song';
    case NoSection = 'no_section';
    case Reading = 'reading';
    case NotProjected = 'not_projected';
    case NoText = 'no_text';
    case NoRefrain = 'no_refrain';
    case NotProjectable = 'not_projectable';
}
