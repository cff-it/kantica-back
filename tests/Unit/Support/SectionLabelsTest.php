<?php

namespace Tests\Unit\Support;

use App\Enums\SectionType;
use App\Models\SongSection;
use App\Support\SectionLabels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Libellé affiché d'une strophe (KAN-97) : « Couplet 2 », « Refrain » ou « Refrain 2 », « Pont »
class SectionLabelsTest extends TestCase
{
    /**
     * @param  list<array{0: SectionType, 1?: int|null, 2?: string|null}>  $sections  [type, numéro saisi, libellé saisi]
     * @param  list<string>  $expected
     */
    #[DataProvider('songs')]
    public function test_each_section_gets_its_label(array $sections, array $expected): void
    {
        $models = array_map(
            fn (array $section) => new SongSection([
                'type'   => $section[0],
                'number' => $section[1] ?? null,
                'label'  => $section[2] ?? null,
            ]),
            $sections,
        );

        $this->assertSame($expected, SectionLabels::of($models));
    }

    /**
     * @return array<string, array{list<array{0: SectionType, 1?: int|null, 2?: string|null}>, list<string>}>
     */
    public static function songs(): array
    {
        return [
            'sans strophe' => [[], [],],
            'refrain unique et couplets numérotés automatiquement' => [
                [[SectionType::Chorus,], [SectionType::Verse,], [SectionType::Verse,],],
                ['Refrain', 'Couplet 1', 'Couplet 2',],
            ],
            'numéro saisi conservé, suite automatique' => [
                [[SectionType::Verse, 3,], [SectionType::Verse,],],
                ['Couplet 3', 'Couplet 4',],
            ],
            'plusieurs refrains' => [
                [[SectionType::Chorus,], [SectionType::Verse,], [SectionType::Chorus,],],
                ['Refrain 1', 'Couplet 1', 'Refrain 2',],
            ],
            'refrain unique numéroté à la main' => [
                [[SectionType::Chorus, 2,], [SectionType::Verse,],],
                ['Refrain 2', 'Couplet 1',],
            ],
            'strophe autre : son libellé, puis son numéro saisi' => [
                [[SectionType::Other, null, 'Pont',], [SectionType::Other, 2, 'Coda',], [SectionType::Verse,],],
                ['Pont', 'Coda 2', 'Couplet 1',],
            ],
            'libellé entouré d\'espaces' => [
                [[SectionType::Other, null, '  Antienne ',],],
                ['Antienne',],
            ],
            'strophe autre sans libellé (donnée ancienne)' => [
                [[SectionType::Other,],],
                ['Autre',],
            ],
        ];
    }
}
