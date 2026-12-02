<?php

namespace Tests\Feature\Mass;

// Réponses simulées de l'AELF (`/v1/messes/{date}/{calendrier}`, KAN-109), de la même forme que les vraies (relevées le 2
// décembre 2026), avec des textes inventés : HTML de l'AELF (`<p>`, `<br />`, `<strong>`, `<em>`, espaces insécables)
trait AelfPayloads
{
    private const string AELF = 'api.aelf.org/v1/messes/';

    /**
     * @param  array<string, mixed>  $informations
     * @param  list<array<string, mixed>>|null  $masses
     * @return array<string, mixed>
     */
    private function aelfPayload(array $informations = [], ?array $masses = null): array
    {
        return [
            'informations' => [
                'date'                => '2026-12-06',
                'zone'                => 'romain',
                'couleur'             => 'violet',
                'annee'               => 'B',
                'temps_liturgique'    => 'avent',
                'semaine'             => '2ème Semaine de l\'Avent',
                'jour'                => 'dimanche',
                'jour_liturgique_nom' => '2ème Dimanche de l\'Avent (semaine II du Psautier)',
                'fete'                => '',
                ...$informations,
            ],
            'messes' => $masses ?? [['nom' => 'Messe du jour', 'lectures' => $this->sundayReadings(),],],
        ];
    }

    /**
     * Les lectures d'un dimanche : 1re lecture, psaume, 2e lecture, Évangile et son verset
     *
     * @return list<array<string, mixed>>
     */
    private function sundayReadings(string $marker = ''): array
    {
        return [
            $this->aelfReading('lecture_1', 'Is 40, 1-5'.$marker, 'Lecture du livre du prophète Isaïe', [
                'titre'   => '« Titre de la première lecture »',
                'contenu' => "<p>Première ligne,<br />\ndeuxième <strong>ligne</strong>.</p>\n\n<p>  Second paragraphe ?\u{00A0}</p>",
            ]),
            $this->aelfReading('psaume', '84 (85), 9ab.10', null, [
                'refrain_psalmique' => "<p>Refrain du psaume,<br />\nsur deux lignes.<br />\n\u{00A0}</p>",
                'contenu'           => "<p>Strophe une,<br />\nsuite.</p>\n\n<p>Strophe deux.</p>",
            ]),
            $this->aelfReading('lecture_2', '2 P 3, 8-14', 'Lecture de la deuxième lettre de saint Pierre apôtre', [
                'titre'   => '« Titre de la deuxième lecture »',
                'contenu' => '<p>Texte de la deuxième lecture.</p>',
            ]),
            $this->aelfReading('evangile', 'Mc 1, 1-8', 'Évangile de Jésus Christ selon saint Marc', [
                'titre'           => '« Titre de l’Évangile »',
                'contenu'         => '<p>Texte de l’<em>Évangile</em>.</p>',
                'verset_evangile' => "<p><strong>Alléluia. Alléluia.</strong><br />\nVerset de l’acclamation.<br />\n<strong>Alléluia.</strong></p>",
                'ref_verset'      => 'cf. Lc 3, 4.6',
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function aelfReading(string $type, string $reference, ?string $intro, array $fields = []): array
    {
        return [
            'type'              => $type,
            'refrain_psalmique' => null,
            'ref_refrain'       => null,
            'titre'             => null,
            'contenu'           => '<p>Texte.</p>',
            'ref'               => $reference,
            'intro_lue'         => $intro,
            'verset_evangile'   => null,
            'ref_verset'        => null,
            ...$fields,
        ];
    }
}
