<?php

namespace Tests\Unit\Enums;

use App\Enums\VoicePart;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VoicePartTest extends TestCase
{
    #[DataProvider('labels')]
    public function test_it_recognises_a_voice_by_its_initial_or_its_name(string $label, ?VoicePart $expected): void
    {
        $this->assertSame($expected, VoicePart::fromLabel($label));
    }

    /**
     * @return array<string, array{string, VoicePart|null}>
     */
    public static function labels(): array
    {
        return [
            'soprano initial'      => ['S', VoicePart::Soprano,],
            'lowercase initial'    => ['s', VoicePart::Soprano,],
            'spaces around'        => [' a ', VoicePart::Alto,],
            'soprano name'         => ['Soprano', VoicePart::Soprano,],
            'alto name'            => ['ALTO', VoicePart::Alto,],
            'tenor initial'        => ['T', VoicePart::Tenor,],
            'tenor with accent'    => ['Ténor', VoicePart::Tenor,],
            'tenor without accent' => ['tenor', VoicePart::Tenor,],
            'bass initial'         => ['B', VoicePart::Bass,],
            'french bass'          => ['Basse', VoicePart::Bass,],
            'english bass'         => ['bass', VoicePart::Bass,],
            'former precise voice' => ['S1', null,],
            'voice type'           => ['Contralto', null,],
            'unknown voice'        => ['Mezzo', null,],
            'empty'                => ['', null,],
        ];
    }

    public function test_each_pupitre_has_its_french_name(): void
    {
        $this->assertSame(
            ['Soprano', 'Alto', 'Ténor', 'Basse',],
            array_map(fn (VoicePart $part): string => $part->label(), VoicePart::cases()),
        );
    }

    // Listes de départ du cadrage du lot 7 (KAN-116), dans l'ordre de la liste
    public function test_each_pupitre_has_its_starting_voice_types(): void
    {
        $this->assertSame(['Léger', 'Lyrique', 'Dramatique',], VoicePart::Soprano->startingTypes());
        $this->assertSame(['Mezzo-soprano', 'Alto', 'Contralto',], VoicePart::Alto->startingTypes());
        $this->assertSame(['Léger', 'Lyrique', 'Dramatique',], VoicePart::Tenor->startingTypes());
        $this->assertSame(['Baryton', 'Basse chantante', 'Basse profonde',], VoicePart::Bass->startingTypes());
    }
}
