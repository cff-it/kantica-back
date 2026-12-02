<?php

namespace App\Enums;

// Type d'un élément de la messe (KAN-107) : dans la structure de la chorale (`mass_part_types`) comme dans une messe
// (`mass_parts`). Un chant reçoit un chant du répertoire ; les autres portent un texte (une lecture, une prière, une annonce,
// une antienne). Certains éléments acceptent les deux : le psaume (lecture, avec un refrain chanté facultatif), la prière
// universelle (prière, avec un refrain chanté), le Credo et le Pater (chants qu'on peut aussi réciter : texte)
enum MassElementKind: string
{
    case Song = 'chant';
    case Reading = 'lecture';
    case Prayer = 'priere';
    case Announcement = 'annonce';
    case Antiphon = 'antienne';
    case Other = 'autre';

    // Un chant porte un chant du répertoire, toujours ; un autre élément, un texte, toujours
    public function alwaysAcceptsSong(): bool
    {
        return $this === self::Song;
    }

    public function alwaysAcceptsText(): bool
    {
        return $this !== self::Song;
    }

    // Une annonce, une prière ou une antienne peut avoir ses diapositives, au choix (« Projeter », KAN-112)
    public function isProjectable(): bool
    {
        return in_array($this, [self::Announcement, self::Prayer, self::Antiphon,], true);
    }
}
