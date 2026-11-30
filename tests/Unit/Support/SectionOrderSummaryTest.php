<?php

namespace Tests\Unit\Support;

use App\Enums\SectionType;
use App\Models\MassSongSection;
use App\Models\SongSection;
use App\Support\SectionOrderSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Résumé de l'ordre de chant d'un cantique de messe (KAN-7, KAN-17) : « R · C1 · R · C2 »
class SectionOrderSummaryTest extends TestCase
{
    /**
     * @param  list<array{0: SectionType, 1?: int|null}>  $sections  sections du cantique : [type, numéro saisi]
     * @param  list<array{0: int, 1: bool}>  $order  [rang de la section dans le cantique, cochée]
     */
    #[DataProvider('orders')]
    public function test_the_summary_follows_the_selected_sections(array $sections, array $order, string $expected): void
    {
        $songSections = collect($sections)->map(function (array $section, int $index) {
            $model = new SongSection(['type' => $section[0], 'number' => $section[1] ?? null,]);
            $model->id = 100 + $index;

            return $model;
        });

        $items = array_map(
            fn (array $item) => new MassSongSection(['song_section_id' => 100 + $item[0], 'selected' => $item[1],]),
            $order,
        );

        $this->assertSame($expected, SectionOrderSummary::of($songSections, $items));
    }

    /**
     * @return array<string, array{list<array{0: SectionType, 1?: int|null}>, list<array{0: int, 1: bool}>, string}>
     */
    public static function orders(): array
    {
        $venez = [[SectionType::Chorus,], [SectionType::Verse,], [SectionType::Verse,], [SectionType::Verse,],];

        return [
            'ordre du répertoire' => [$venez, [[0, true,], [1, true,], [2, true,], [3, true,],], 'R · C1 · C2 · C3',],
            // Maquette : refrain répété, troisième couplet décoché
            'refrain répété, couplet décoché' => [
                $venez,
                [[0, true,], [1, true,], [0, true,], [2, true,], [3, false,],],
                'R · C1 · R · C2',
            ],
            'numéro saisi puis suite' => [
                [[SectionType::Verse, 3,], [SectionType::Verse,],],
                [[0, true,], [1, true,],],
                'C3 · C4',
            ],
            'pont' => [
                [[SectionType::Verse,], [SectionType::Bridge,],],
                [[0, true,], [1, true,],],
                'C1 · P',
            ],
            // Kyrie, Sanctus ou Agnus Dei grégoriens de la maquette
            'une seule section' => [[[SectionType::Verse,],], [[0, true,],], SectionOrderSummary::FULL_TEXT,],
            'une seule section, décochée' => [[[SectionType::Verse,],], [[0, false,],], '',],
            'rien de coché' => [$venez, [[0, false,], [1, false,], [2, false,], [3, false,],], '',],
            'cantique sans section' => [[], [], '',],
        ];
    }

    // Un élément qui renvoie à une section inconnue du cantique (section retirée entre-temps) est ignoré
    public function test_an_unknown_section_is_ignored(): void
    {
        $section = new SongSection(['type' => SectionType::Chorus,]);
        $section->id = 1;

        $items = [
            new MassSongSection(['song_section_id' => 1, 'selected' => true,]),
            new MassSongSection(['song_section_id' => 99, 'selected' => true,]),
        ];

        $this->assertSame(SectionOrderSummary::FULL_TEXT, SectionOrderSummary::of(collect([$section,]), $items));
    }
}
