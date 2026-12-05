<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\MemberRecordDTO;
use Illuminate\Validation\Rule;

/**
 * Modification de la fiche de recensement complète d'un membre par le bureau ou l'admin (US-08, écran
 * « Modifier la fiche »). Champs et validations : voir MemberRecordRequest.
 *
 * Le PUT est complet : seuls le nom et le prénom doivent être remplis, mais la fiche est envoyée en entier. Les clés
 * obligatoires jusqu'au 5 décembre 2026 (KEYS_TO_SEND) doivent toujours l'être, avec `null` pour effacer la valeur :
 * absentes, la requête est refusée (422) comme avant, au lieu d'effacer sans le dire le pupitre, les sacrements ou le contact
 * d'urgence d'un choriste (revue de la PR). Un autre champ facultatif absent est effacé, comme avant. Seule exception, le
 * type de voix (KAN-116 ; ancienne voix précise S1, A2…), qu'un écran d'avant KAN-116 n'envoie pas : sans clé `voice`, il
 * reste inchangé tant que le pupitre ne change pas.
 *
 * L'email est celui du compte (identifiant de connexion) : il n'est pas modifiable ici. La photo non plus.
 */
class UpdateMemberProfileRequest extends MemberRecordRequest
{
    // Clés à envoyer => libellé du message. Celle d'un bloc (`baptism.date`) n'est exigée que si le bloc est envoyé : un bloc
    // à null efface tout le sacrement ou tout le contact d'urgence
    private const array KEYS_TO_SEND = [
        'voice_group'                     => 'le pupitre',
        'phone'                           => 'le téléphone',
        'birth_date'                      => 'la date de naissance',
        'birth_place'                     => 'le lieu de naissance',
        'address'                         => 'l\'adresse',
        'adhesion_date'                   => 'la date d\'adhésion à la chorale',
        'baptism'                         => 'le baptême',
        'baptism.date'                    => 'la date du baptême',
        'baptism.place'                   => 'le lieu du baptême',
        'first_communion'                 => 'la première communion',
        'first_communion.date'            => 'la date de la première communion',
        'first_communion.place'           => 'le lieu de la première communion',
        'confirmation'                    => 'la confirmation',
        'confirmation.date'               => 'la date de la confirmation',
        'confirmation.place'              => 'le lieu de la confirmation',
        'emergency_contact'               => 'le contact en cas d\'urgence',
        'emergency_contact.relationships' => 'les liens avec le contact en cas d\'urgence',
        'emergency_contact.name'          => 'le nom de la personne à contacter',
        'emergency_contact.phone'         => 'le numéro de téléphone à contacter',
    ];

    public function rules(): array
    {
        $rules = parent::rules();

        foreach (array_keys(self::KEYS_TO_SEND) as $key) {
            $present = str_contains($key, '.')
                ? Rule::when(is_array($this->input(strstr($key, '.', true))), ['present',])
                : 'present';

            $rules[$key] = [$present, ...$rules[$key],];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = parent::messages();

        foreach (self::KEYS_TO_SEND as $key => $label) {
            $messages[$key.'.present'] = "Il manque {$label} : envoyez toute la fiche (null pour effacer une valeur).";
        }

        return $messages;
    }

    public function toDTO(): MemberRecordDTO
    {
        return $this->record();
    }
}
