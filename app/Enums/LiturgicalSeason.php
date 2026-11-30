<?php

namespace App\Enums;

// Temps liturgique d'une messe (KAN-21, badge « Temps » de la liste) : calculé d'après la date par LiturgicalCalendar, jamais
// saisi (décision du cadrage, 30 novembre 2026). Libellés et couleurs de la charte (vert, violet, or) côté front
enum LiturgicalSeason: string
{
    case Advent = 'advent';
    case Christmas = 'christmas';
    case Lent = 'lent';
    case Easter = 'easter';
    case Ordinary = 'ordinary';
}
