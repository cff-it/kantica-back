<?php

namespace Tests\Feature\Member\Concerns;

trait BuildsMemberRecords
{
    /**
     * Payload valide de PUT /api/members/{uuid} : la fiche complète de l'écran « Modifier la fiche », avec des dates
     * partielles (adhésion au mois, baptême au mois, première communion à l'année) et sans mariage.
     *
     * @param  array<string, mixed>  $overrides  remplace des clés de premier niveau (un bloc se remplace en entier)
     * @return array<string, mixed>
     */
    protected function recordPayload(array $overrides = []): array
    {
        return [
            'last_name'                  => 'Razafy',
            'first_name'                 => 'Hantaniaina',
            'voice_group'                => 'B',
            'voice'                      => 'Baryton',
            'phone'                      => '032 98 765 43',
            'birth_date'                 => '12/03/1998',
            'birth_place'                => 'Antananarivo',
            'address'                    => 'Lot IVB 12 Faravohitra, Antananarivo',
            'social_pseudo'              => 'Hanta Rasoa',
            'region_registration_number' => '1234 Faravohitra',
            'adhesion_date'              => 'Septembre 2019',
            'engagement_date'            => '08/12/2020',
            'engagement_place'           => 'Ecar Faravohitra',
            'baptism'                    => ['date' => '05/1998', 'place' => 'Ecar Faravohitra',],
            'first_communion'            => ['date' => '2008', 'place' => 'Ecar Faravohitra',],
            'confirmation'               => ['date' => '15/08/2012', 'place' => 'Cathédrale Andohalo',],
            'marriage'                   => ['spouse' => null, 'date' => null, 'place' => null,],
            'emergency_contact'          => [
                'relationships' => ['Parents',],
                'name'          => 'RASOANAIVO Papa, RASOANAIVO Maman',
                'phone'         => '034 00 000 02 / 033 00 000 03',
            ],
            ...$overrides,
        ];
    }

    /**
     * Payload de PUT /api/members/{uuid} d'une fiche vidée jusqu'aux noms : chaque clé que la modification exige (voir
     * UpdateMemberProfileRequest) est envoyée à null, sacrements et contact d'urgence compris (bloc entier à null).
     *
     * @return array<string, mixed>
     */
    protected function emptyRecordPayload(string $lastName, string $firstName): array
    {
        return [
            'last_name'         => $lastName,
            'first_name'        => $firstName,
            'voice_group'       => null,
            'phone'             => null,
            'birth_date'        => null,
            'birth_place'       => null,
            'address'           => null,
            'adhesion_date'     => null,
            'baptism'           => null,
            'first_communion'   => null,
            'confirmation'      => null,
            'emergency_contact' => null,
        ];
    }

    /**
     * Fiche attendue dans `data.profile` après l'écriture de `recordPayload()` : les dates sont écrites au format de
     * la précision connue (1998-03-12, 1998-05 ou 2008) et l'email est celui du compte.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function expectedRecord(?string $contactMail, array $overrides = []): array
    {
        return [
            'last_name'                  => 'Razafy',
            'first_name'                 => 'Hantaniaina',
            'voice_group'                => 'B',
            'voice'                      => 'Baryton',
            'phone'                      => '032 98 765 43',
            'contact_mail'               => $contactMail,
            'completed'                  => true,
            'birth_date'                 => '1998-03-12',
            'birth_place'                => 'Antananarivo',
            'address'                    => 'Lot IVB 12 Faravohitra, Antananarivo',
            'social_pseudo'              => 'Hanta Rasoa',
            'region_registration_number' => '1234 Faravohitra',
            'picture_url'                => null,
            'adhesion_date'              => '2019-09',
            'engagement_date'            => '2020-12-08',
            'engagement_place'           => 'Ecar Faravohitra',
            'baptism'                    => ['date' => '1998-05', 'place' => 'Ecar Faravohitra',],
            'first_communion'            => ['date' => '2008', 'place' => 'Ecar Faravohitra',],
            'confirmation'               => ['date' => '2012-08-15', 'place' => 'Cathédrale Andohalo',],
            'marriage'                   => ['spouse' => null, 'date' => null, 'place' => null,],
            'emergency_contact'          => [
                'relationships' => ['Parents',],
                'name'          => 'RASOANAIVO Papa, RASOANAIVO Maman',
                'phone'         => '034 00 000 02 / 033 00 000 03',
            ],
            ...$overrides,
        ];
    }

    /**
     * Fiche attendue dans `data.profile` d'un membre qui n'a que son nom et son prénom (ajouté ainsi par le bureau, ou fiche
     * vidée) : la ligne du profil existe (`completed`), chaque bloc garde sa forme avec des champs nuls.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function emptyRecord(string $lastName, string $firstName, ?string $contactMail = null, array $overrides = []): array
    {
        return [
            'last_name'                  => $lastName,
            'first_name'                 => $firstName,
            'voice_group'                => null,
            'voice'                      => null,
            'phone'                      => null,
            'contact_mail'               => $contactMail,
            'completed'                  => true,
            'birth_date'                 => null,
            'birth_place'                => null,
            'address'                    => null,
            'social_pseudo'              => null,
            'region_registration_number' => null,
            'picture_url'                => null,
            'adhesion_date'              => null,
            'engagement_date'            => null,
            'engagement_place'           => null,
            'baptism'                    => ['date' => null, 'place' => null,],
            'first_communion'            => ['date' => null, 'place' => null,],
            'confirmation'               => ['date' => null, 'place' => null,],
            'marriage'                   => ['spouse' => null, 'date' => null, 'place' => null,],
            'emergency_contact'          => ['relationships' => [], 'name' => null, 'phone' => null,],
            ...$overrides,
        ];
    }
}
