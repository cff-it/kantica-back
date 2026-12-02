<?php

namespace Tests\Unit\Support;

use App\Support\AelfDay;
use App\Support\AelfText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Lecture d'une réponse de l'AELF (KAN-109) : nom proposé pour la messe, lectures retenues, texte nettoyé
class AelfDayTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, string|null}>
     */
    public static function names(): array
    {
        return [
            'dimanche et psautier'   => [['jour_liturgique_nom' => '2ème Dimanche de l\'Avent (semaine II du Psautier)',], '2e dimanche de l\'Avent',],
            'premier dimanche'       => [['jour_liturgique_nom' => '1er Dimanche de l\'Avent (semaine I du Psautier)',], '1er dimanche de l\'Avent',],
            'temps ordinaire'        => [['jour_liturgique_nom' => '33ème Dimanche du Temps Ordinaire',], '33e dimanche du Temps Ordinaire',],
            'psautier entre crochets' => [['jour_liturgique_nom' => 'Résurrection du Seigneur [Psautier semaine propre]',], 'Résurrection du Seigneur',],
            'fête'                   => [['jour_liturgique_nom' => 'Nativité du Seigneur',], 'Nativité du Seigneur',],
            'férie'                  => [['jour_liturgique_nom' => 'de la férie', 'jour' => 'mercredi', 'semaine' => '1ère Semaine de l\'Avent',], 'Mercredi de la 1re semaine de l\'Avent',],
            'férie du temps ordinaire' => [['jour_liturgique_nom' => 'de la férie', 'jour' => 'lundi', 'semaine' => '33ème Semaine du Temps Ordinaire',], 'Lundi de la 33e semaine du Temps Ordinaire',],
            'férie sans semaine'     => [['jour_liturgique_nom' => 'de la férie', 'jour' => 'mercredi', 'semaine' => null,], null,],
            'sans informations'      => [[], null,],
        ];
    }

    #[DataProvider('names')]
    public function test_the_proposed_name(array $informations, ?string $expected): void
    {
        $this->assertSame($expected, AelfDay::fromPayload(['informations' => $informations, 'messes' => [],])->name);
    }

    // La première lecture de chaque type ; un cantique tient lieu de psaume, sans « Ps » ; une lecture vide est ignorée
    public function test_the_readings_kept(): void
    {
        $day = AelfDay::fromPayload(['informations' => [], 'messes' => [
            ['nom' => 'Messe du jour', 'lectures' => [
                ['type' => 'lecture_1', 'ref' => 'Ex 14, 15', 'contenu' => '<p>A</p>',],
                ['type' => 'cantique', 'ref' => 'Ex 15, 1b', 'refrain_psalmique' => '<p>Chantons</p>', 'contenu' => '<p>B</p>',],
                ['type' => 'lecture_1', 'ref' => 'Autre', 'contenu' => '<p>C</p>',],
                ['type' => 'lecture_2', 'ref' => '', 'contenu' => '', 'titre' => null,],
                ['type' => 'sequence', 'ref' => '', 'contenu' => '<p>Séquence</p>',],
                ['type' => 'evangile', 'ref' => 'Jn  20, 1-9', 'contenu' => '<p>D</p>',],
            ],],
        ],]);

        $this->assertSame(['lecture_1', 'psaume', 'evangile',], array_keys($day->readings));
        $this->assertSame('Ex 14, 15', $day->readings['lecture_1']->reference);
        $this->assertSame('Ex 15, 1b', $day->readings['psaume']->reference);
        $this->assertSame('Chantons', $day->readings['psaume']->title);
        $this->assertSame('Jn 20, 1-9', $day->readings['evangile']->reference);
    }

    // Une référence anormalement longue est coupée à 255 caractères (sa colonne) ; un psaume garde son « Ps » (revue de la PR)
    public function test_a_long_reference_is_cut_to_its_column(): void
    {
        $day = AelfDay::fromPayload(['informations' => [], 'messes' => [
            ['nom' => 'Messe du jour', 'lectures' => [
                ['type' => 'lecture_1', 'ref' => str_repeat('É', 300), 'contenu' => '<p>A</p>',],
                ['type' => 'psaume', 'ref' => '84 '.str_repeat('x', 300), 'contenu' => '<p>B</p>',],
            ],],
        ],]);

        $this->assertSame(str_repeat('É', 255), $day->readings['lecture_1']->reference);
        $this->assertSame(255, mb_strlen($day->readings['psaume']->reference));
        $this->assertStringStartsWith('Ps 84 ', $day->readings['psaume']->reference);
    }

    // Sans « Messe du jour », la première messe qui a des lectures ; aucune : aucune lecture
    public function test_the_mass_kept(): void
    {
        $readings = fn (string $reference) => [['type' => 'lecture_1', 'ref' => $reference, 'contenu' => '<p>A</p>',],];

        $this->assertSame('Nuit', AelfDay::fromPayload(['messes' => [
            ['nom' => 'Samedi saint', 'lectures' => [],],
            ['nom' => 'Messe de la nuit', 'lectures' => $readings('Nuit'),],
            ['nom' => 'Messe de l\'aurore', 'lectures' => $readings('Aurore'),],
        ],])->readings['lecture_1']->reference);
        $this->assertSame([], AelfDay::fromPayload(['messes' => [['nom' => 'Samedi saint', 'lectures' => [],],],])->readings);
        $this->assertSame([], AelfDay::fromPayload([])->readings);
    }

    public function test_the_text_is_cleaned(): void
    {
        $this->assertSame(
            "Une ligne,\nla suivante.\n\nUn paragraphe ? » avec espace insécable",
            AelfText::clean("<p>Une ligne,<br />\nla <strong>suivante</strong>.</p>\n\n<p>\u{00A0}Un\nparagraphe ? » avec espace insécable\u{00A0}</p>\n\n<p> </p>"),
        );
        // L'espace insécable avant « ? » reste
        $this->assertSame("Seigneur Dieu\u{00A0}?", AelfText::clean("<p>Seigneur Dieu\u{00A0}?</p>"));
        $this->assertNull(AelfText::clean('<p> </p>'));
        $this->assertNull(AelfText::clean(null));
        $this->assertSame('« Un titre »', AelfText::line("« Un\n titre »"));
    }
}
