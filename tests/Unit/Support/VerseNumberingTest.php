<?php

namespace Tests\Unit\Support;

use App\Enums\SectionType;
use App\Models\SongSection;
use App\Support\VerseNumbering;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Numéro affiché des strophes (KAN-25, étendu aux refrains par KAN-97)
class VerseNumberingTest extends TestCase
{
    /**
     * @param  list<array{0: SectionType, 1?: int}>  $sections  [type, numéro saisi facultatif] dans l'ordre du cantique
     * @param  list<int|null>  $expected
     */
    #[DataProvider('songs')]
    public function test_each_section_gets_the_number_of_its_badge(array $sections, array $expected): void
    {
        $models = array_map(
            fn (array $section) => new SongSection(['type' => $section[0], 'number' => $section[1] ?? null,]),
            $sections,
        );

        $this->assertSame($expected, VerseNumbering::displayNumbers($models));
    }

    /**
     * @return array<string, array{list<array{0: SectionType, 1?: int}>, list<int|null>}>
     */
    public static function songs(): array
    {
        return [
            'sans section' => [[], [],],
            // Maquette « Fiche cantique » : le refrain saisi une fois, puis deux couplets sans numéro
            'refrain puis couplets sans numéro' => [
                [[SectionType::Chorus,], [SectionType::Verse,], [SectionType::Verse,],],
                [null, 1, 2,],
            ],
            'numéros saisis gardés, même avec des trous' => [
                [[SectionType::Verse, 1,], [SectionType::Verse, 2,], [SectionType::Verse, 5,],],
                [1, 2, 5,],
            ],
            'un couplet sans numéro suit le précédent' => [
                [[SectionType::Verse, 3,], [SectionType::Verse,], [SectionType::Chorus,], [SectionType::Verse,],],
                [3, 4, null, 5,],
            ],
            'un numéro saisi relance la suite, même plus petit' => [
                [
                    [SectionType::Verse,],
                    [SectionType::Verse, 5,],
                    [SectionType::Verse,],
                    [SectionType::Verse, 1,],
                    [SectionType::Verse,],
                ],
                [1, 5, 6, 1, 2,],
            ],
            'un numéro saisi plus petit que le précédent est gardé' => [
                [[SectionType::Verse, 3,], [SectionType::Verse, 1,], [SectionType::Verse,],],
                [3, 1, 2,],
            ],
            // La borne de 999 vaut pour la saisie (`number`) ; le numéro affiché, lui, peut la dépasser
            'la suite peut dépasser 999' => [
                [[SectionType::Verse, 999,], [SectionType::Verse,],],
                [999, 1000,],
            ],
            // KAN-97 : un numéro saisi s'affiche aussi pour un refrain ou une strophe « autre », sans interrompre les couplets
            'refrain et strophe autre numérotés' => [
                [[SectionType::Verse,], [SectionType::Chorus, 2,], [SectionType::Other, 7,], [SectionType::Verse,],],
                [1, 2, 7, 2,],
            ],
            'refrain unique sans numéro' => [
                [[SectionType::Chorus,], [SectionType::Verse,],],
                [null, 1,],
            ],
            'plusieurs refrains numérotés d\'après leur ordre' => [
                [[SectionType::Chorus,], [SectionType::Verse,], [SectionType::Chorus,], [SectionType::Verse,], [SectionType::Chorus,],],
                [1, 1, 2, 2, 3,],
            ],
            'un refrain numéroté relance la suite des refrains' => [
                [[SectionType::Chorus, 3,], [SectionType::Chorus,],],
                [3, 4,],
            ],
            'strophe autre sans numéro' => [
                [[SectionType::Other,], [SectionType::Verse,],],
                [null, 1,],
            ],
        ];
    }
}
