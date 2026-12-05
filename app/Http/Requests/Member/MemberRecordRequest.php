<?php

namespace App\Http\Requests\Member;

use App\DTOs\Member\MemberEmergencyContactDTO;
use App\DTOs\Member\MemberMarriageDTO;
use App\DTOs\Member\MemberRecordDTO;
use App\DTOs\Member\MemberSacramentDTO;
use App\Rules\PartialDateRule;
use App\Support\PartialDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fiche de recensement complète d'un membre écrite par le bureau ou l'admin : champs et validations communs à la
 * modification (UpdateMemberProfileRequest) et à l'ajout d'un membre (CreateMemberRequest).
 *
 * Seuls le nom et le prénom sont obligatoires (correction hors ticket du 5 décembre 2026 : un membre s'ajoute avec son nom
 * et son prénom, le reste de la fiche se remplit plus tard) ; à la modification, la fiche est envoyée en entier (voir
 * UpdateMemberProfileRequest). Les dates des sacrements, de l'adhésion, de l'engagement et du mariage peuvent être données
 * au jour, au mois ou à l'année seulement (voir PartialDate). La date de naissance, quand elle est donnée, est complète.
 *
 * L'email est celui du compte (identifiant de connexion) et la photo n'est pas gérée ici : ils ne font pas partie de la fiche.
 */
abstract class MemberRecordRequest extends FormRequest
{
    // Sacrements : clé du payload => [libellé de la date, libellé du lieu]
    private const array SACRAMENTS = [
        'baptism'         => ['La date du baptême', 'Le lieu du baptême',],
        'first_communion' => ['La date de la première communion', 'Le lieu de la première communion',],
        'confirmation'    => ['La date de la confirmation', 'Le lieu de la confirmation',],
    ];

    // Longueur de la colonne `user_emergency_contacts.relationship`, où les liens sont joints par une virgule
    private const int RELATIONSHIPS_MAX_LENGTH = 100;

    public function authorize(): bool
    {
        // Contrôlé en amont par MemberProfilePolicy (middleware `can` de la route)
        return true;
    }

    public function rules(): array
    {
        $voiceGroup = $this->input('voice_group');

        return [
            'last_name'   => ['required', 'string', 'max:100',],
            'first_name'  => ['required', 'string', 'max:100',],
            // Pupitre (S, A, T, B)
            'voice_group' => ['nullable', 'string', Rule::exists('voice_groups', 'abbreviation'),],
            // Type de voix (KAN-116 ; ancienne voix précise S1, S2…), par son nom dans le pupitre choisi : sans pupitre, aucun
            // type n'est accepté
            'voice'       => [
                'bail',
                'nullable',
                Rule::prohibitedIf(blank($voiceGroup)),
                'string',
                Rule::exists('voices', 'name')->where(fn ($query) => $query->whereIn(
                    'vocal_group_id',
                    fn ($groups) => $groups->select('id')
                        ->from('voice_groups')
                        ->where('abbreviation', is_string($voiceGroup) ? $voiceGroup : ''),
                )),
            ],
            'phone'       => ['nullable', 'string', 'max:30',],

            'birth_date'                 => ['nullable', new PartialDateRule('La date de naissance', dayRequired: true),],
            'birth_place'                => ['nullable', 'string', 'max:255',],
            'address'                    => ['nullable', 'string', 'max:2000',],
            'social_pseudo'              => ['nullable', 'string', 'max:255',],
            'region_registration_number' => ['nullable', 'string', 'max:255',],

            'adhesion_date'    => ['nullable', new PartialDateRule('La date d\'adhésion à la chorale'),],
            'engagement_date'  => ['nullable', new PartialDateRule('La date d\'engagement'),],
            'engagement_place' => ['nullable', 'string', 'max:255',],

            ...$this->sacramentRules(),

            'marriage'        => ['nullable', 'array',],
            'marriage.spouse' => ['nullable', 'string', 'max:255',],
            'marriage.date'   => ['nullable', new PartialDateRule('La date du mariage'),],
            'marriage.place'  => ['nullable', 'string', 'max:255',],

            'emergency_contact'                 => ['nullable', 'array',],
            'emergency_contact.relationships'   => [
                'nullable',
                'array',
                'max:10',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_array($value) && mb_strlen(implode(', ', $value)) > self::RELATIONSHIPS_MAX_LENGTH) {
                        $fail('Les liens avec le contact en cas d\'urgence sont trop longs.');
                    }
                },
            ],
            'emergency_contact.relationships.*' => ['string', 'max:50', 'not_regex:/,/',],
            'emergency_contact.name'            => ['nullable', 'string', 'max:255',],
            'emergency_contact.phone'           => ['nullable', 'string', 'max:50',],
        ];
    }

    public function messages(): array
    {
        // Champ => libellé : sert au message « ne doit pas dépasser :max caractères »
        $labels = [
            'last_name'                  => 'Le nom',
            'first_name'                 => 'Le prénom',
            'phone'                      => 'Le téléphone',
            'birth_place'                => 'Le lieu de naissance',
            'address'                    => 'L\'adresse',
            'social_pseudo'              => 'Le pseudo',
            'region_registration_number' => 'Le matricule',
            'engagement_place'           => 'Le lieu de l\'engagement',
            'marriage.spouse'            => 'Le conjoint',
            'marriage.place'             => 'Le lieu du mariage',
            'emergency_contact.name'     => 'Le nom de la personne à contacter',
            'emergency_contact.phone'    => 'Le numéro de téléphone à contacter',
        ];

        foreach (self::SACRAMENTS as $key => [, $placeLabel]) {
            $labels[$key.'.place'] = $placeLabel;
        }

        $messages = [
            'last_name.required'                          => 'Le nom est obligatoire.',
            'first_name.required'                         => 'Le prénom est obligatoire.',
            'voice_group.exists'                          => 'Le pupitre doit être S, A, T ou B.',
            'voice.prohibited'                            => 'Choisissez d\'abord le pupitre de ce type de voix.',
            'voice.string'                                => 'Le type de voix doit être un texte.',
            'voice.exists'                                => 'Ce type de voix n\'existe pas dans le pupitre choisi.',
            'emergency_contact.relationships.max'         => 'Choisissez au plus :max liens avec le contact en cas d\'urgence.',
            'emergency_contact.relationships.*.max'       => 'Un lien avec le contact ne doit pas dépasser :max caractères.',
            'emergency_contact.relationships.*.not_regex' => 'Un lien avec le contact ne peut pas contenir de virgule.',
        ];

        foreach ($labels as $field => $label) {
            $messages[$field.'.max'] = $label.' ne doit pas dépasser :max caractères.';
        }

        return $messages;
    }

    protected function record(): MemberRecordDTO
    {
        return new MemberRecordDTO(
            lastName: $this->input('last_name'),
            firstName: $this->input('first_name'),
            voiceGroup: $this->input('voice_group'),
            voice: $this->validated('voice'),
            voiceProvided: $this->has('voice'),
            phone: $this->input('phone'),
            birthDate: $this->optionalDate('birth_date'),
            birthPlace: $this->input('birth_place'),
            address: $this->input('address'),
            socialPseudo: $this->input('social_pseudo'),
            registrationNumber: $this->input('region_registration_number'),
            adhesionDate: $this->optionalDate('adhesion_date'),
            engagementDate: $this->optionalDate('engagement_date'),
            engagementPlace: $this->input('engagement_place'),
            baptism: $this->sacrament('baptism'),
            firstCommunion: $this->sacrament('first_communion'),
            confirmation: $this->sacrament('confirmation'),
            marriage: $this->marriage(),
            emergencyContact: $this->emergencyContact(),
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function sacramentRules(): array
    {
        $rules = [];

        foreach (self::SACRAMENTS as $key => [$dateLabel]) {
            $rules[$key] = ['nullable', 'array',];
            $rules[$key.'.date'] = ['nullable', new PartialDateRule($dateLabel),];
            $rules[$key.'.place'] = ['nullable', 'string', 'max:255',];
        }

        return $rules;
    }

    // Sans date ni lieu, le sacrement n'est pas renseigné : la ligne existante est supprimée
    private function sacrament(string $key): ?MemberSacramentDTO
    {
        $date = $this->optionalDate($key.'.date');
        $place = $this->input($key.'.place');

        if ($date === null && $place === null) {
            return null;
        }

        return new MemberSacramentDTO(date: $date, place: $place);
    }

    // Sans conjoint, date ni lieu, il n'y a pas de mariage : la ligne existante est supprimée
    private function marriage(): ?MemberMarriageDTO
    {
        $spouse = $this->input('marriage.spouse');
        $date = $this->optionalDate('marriage.date');
        $place = $this->input('marriage.place');

        if ($spouse === null && $date === null && $place === null) {
            return null;
        }

        return new MemberMarriageDTO(spouse: $spouse, date: $date, place: $place);
    }

    // Sans lien, nom ni numéro, il n'y a pas de contact en cas d'urgence : la ligne existante est supprimée
    private function emergencyContact(): ?MemberEmergencyContactDTO
    {
        $relationships = array_values(array_unique($this->input('emergency_contact.relationships') ?? []));
        $name = $this->input('emergency_contact.name');
        $phone = $this->input('emergency_contact.phone');

        if ($relationships === [] && $name === null && $phone === null) {
            return null;
        }

        return new MemberEmergencyContactDTO(relationships: $relationships, name: $name, phone: $phone);
    }

    // Les dates sont déjà validées : une date donnée est lisible
    private function optionalDate(string $key): ?PartialDate
    {
        $value = $this->input($key);

        return $value === null ? null : PartialDate::tryParse((string) $value);
    }
}
