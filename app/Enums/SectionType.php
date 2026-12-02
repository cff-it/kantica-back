<?php

namespace App\Enums;

// Type d'une strophe (`song_sections.type`, KAN-97) : couplet, refrain, ou « autre » avec un libellé saisi à la main
// (`song_sections.label` : « Pont », « Coda », « Antienne »…). L'ancien type « pont » est devenu un « autre » libellé
// « Pont » (migration 2026_12_02_000001)
enum SectionType: string
{
    case Verse = 'couplet';
    case Chorus = 'refrain';
    case Other = 'autre';
}
