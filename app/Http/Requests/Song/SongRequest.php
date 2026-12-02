<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\SongSectionDTO;
use App\Enums\SectionType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Champs et validations communs à l'ajout (CreateSongRequest) et à la modification (UpdateSongRequest) d'un cantique,
 * avec la liste ordonnée de ses strophes : `sections: [{id?, type: "couplet"|"refrain"|"autre", label?, number?, text}]`.
 * `label` : libellé d'une strophe « autre » (« Pont », « Coda »), obligatoire pour ce type et refusé pour les autres (KAN-97).
 *
 * L'ordre de la liste est l'ordre des sections. Le numéro (Couplet 1, 2, 3) est saisi, facultatif et sans contrôle d'unicité.
 * Un cantique a au moins une section (KAN-13) : obligatoires à l'ajout ; à la modification, `sections` absent ou `null`
 * laisse les sections inchangées, mais `[]` est refusé (422), faute de pouvoir supprimer toutes les paroles.
 *
 * La référence est unique dans le répertoire (KAN-13 : « la référence fait foi »). Comparaison exacte, après retrait des
 * espaces : « 041 » et « 41 » sont deux références. Un cantique sans référence n'en réserve aucune.
 *
 * Les catégories (`category_ids`, KAN-95, anciens thèmes liturgiques de KAN-23) : un chant peut en avoir plusieurs, dans
 * plusieurs familles, choisies parmi les catégories existantes. `null` ou `[]` : aucune catégorie. Absent : aucune à l'ajout,
 * et catégories inchangées à la modification, comme les strophes (revue de la PR de KAN-23 : un client qui ne connaît pas
 * les catégories ne doit pas les effacer).
 *
 * Les noms usuels (`aliases`, KAN-98) : 10 au plus, 255 caractères chacun, sans doublon (sans tenir compte de la casse ni des
 * accents) ni vide. `null` ou `[]` : aucun. Absents : aucun à l'ajout, inchangés à la modification.
 *
 * Les liens (`links: [{url}]`, KAN-100) : 10 au plus, adresses https de 2000 caractères au plus, sans doublon ; le type
 * (YouTube ou autre) est déduit de l'adresse. `null` ou `[]` : aucun. Absents : aucun à l'ajout, inchangés à la modification.
 *
 * La messe chantée (`mass_setting_id`, KAN-99) : une au plus, existante. `null` : aucune. Absente : aucune à l'ajout,
 * inchangée à la modification.
 *
 * Les livrets (`libretti: [{libretto_id, page}]`, KAN-96) : la page du chant dans chaque livret, de 1 à 9999, une fois par
 * livret ; plusieurs chants peuvent partager une page. `null` ou `[]` : aucun livret. Absents : aucun à l'ajout, inchangés à
 * la modification, comme les catégories.
 */
abstract class SongRequest extends FormRequest
{
    // Bornes larges pour un cantique : un couplet ou une note tient en quelques lignes
    private const SECTIONS_MAX_COUNT = 100;

    private const SECTION_TEXT_MAX_LENGTH = 5000;

    // Libellé d'une strophe « autre » : un mot ou deux (« Pont », « Antienne d'ouverture »), au-dessus de la strophe
    private const SECTION_LABEL_MAX_LENGTH = 50;

    private const NOTES_MAX_LENGTH = 2000;

    // Un chant se range sous quelques catégories (Noël, Kyrie, Marial…), pas sous toutes
    private const CATEGORIES_MAX_COUNT = 20;

    // Quelques enregistrements par chant (YouTube, site de partitions…)
    private const LINKS_MAX_COUNT = 10;

    // Quelques noms sous lesquels un chant est connu (décision du cadrage)
    private const ALIASES_MAX_COUNT = 10;

    // Une chorale a quelques livrets, pas des dizaines
    private const LIBRETTI_MAX_COUNT = 20;

    // Une page de livret tient sur quatre chiffres (décision du cadrage)
    private const PAGE_MAX = 9999;

    // Identifiant borné à 18 chiffres, comme ceux des routes : au-delà, `exists` comparerait la valeur à une colonne
    // `bigint`, d'où une erreur 500 sous PostgreSQL (revue de la PR, même défaut que `song_id` de KAN-7)
    private const MAX_ID = 999999999999999999;

    public function rules(): array
    {
        return [
            'title'     => ['required', 'string', 'max:255',],
            'author'    => ['nullable', 'string', 'max:255',],
            // `ignore` : à la modification, le cantique garde sa propre référence ; absent de la route à l'ajout (aucune exclusion)
            'reference' => ['nullable', 'string', 'max:50', Rule::unique('songs', 'reference')->ignore($this->route('song')),],
            'notes'     => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH,],
            // Noms usuels (KAN-98) : null ou [] : aucun ; absents d'un PUT : inchangés
            // `list` : la règle anti-doublon lit le rang de chaque nom ; un objet JSON (« {"a": "x"} ») est refusé (revue)
            'aliases'   => ['nullable', 'array', 'list', 'max:'.self::ALIASES_MAX_COUNT,],
            'aliases.*' => ['required', 'string', 'max:255', $this->distinctAliasRule(),],
            // Catégories (KAN-95) : plusieurs possibles ; null ou [] : aucune ; absentes d'un PUT : inchangées
            'category_ids'   => ['nullable', 'array', 'max:'.self::CATEGORIES_MAX_COUNT,],
            'category_ids.*' => ['integer', 'min:1', 'max:'.self::MAX_ID, 'distinct', Rule::exists('song_categories', 'id'),],
            // Liens (KAN-100) : https seulement ; null ou [] : aucun ; absents d'un PUT : inchangés
            'links'       => ['nullable', 'array', 'list', 'max:'.self::LINKS_MAX_COUNT,],
            'links.*'     => ['array',],
            'links.*.url' => ['required', 'string', 'max:2000', 'url:https', 'distinct',],
            // Messe chantée (KAN-99) : une au plus ; null : aucune ; absente d'un PUT : inchangée
            'mass_setting_id' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_ID, Rule::exists('mass_settings', 'id'),],
            // Livrets (KAN-96) : une page par livret ; null ou [] : aucun ; absents d'un PUT : inchangés
            'libretti'               => ['nullable', 'array', 'max:'.self::LIBRETTI_MAX_COUNT,],
            'libretti.*'             => ['array',],
            'libretti.*.libretto_id' => ['required', 'integer', 'min:1', 'max:'.self::MAX_ID, 'distinct', Rule::exists('libretti', 'id'),],
            'libretti.*.page'        => ['required', 'integer', 'min:1', 'max:'.self::PAGE_MAX,],

            // Chaque section est une écriture en base (et une règle `exists` à la modification) : la liste est bornée
            'sections'          => [...$this->sectionsPresenceRules(), 'array', 'min:1', 'max:'.self::SECTIONS_MAX_COUNT,],
            'sections.*'        => ['array',],
            'sections.*.id'     => $this->sectionIdRules(),
            'sections.*.type'   => ['required', Rule::enum(SectionType::class),],
            // Libellé d'une strophe « autre » (KAN-97) : obligatoire pour ce type, refusé pour un couplet ou un refrain
            'sections.*.label'  => [
                'nullable',
                'required_if:sections.*.type,'.SectionType::Other->value,
                'prohibited_unless:sections.*.type,'.SectionType::Other->value,
                'string',
                'max:'.self::SECTION_LABEL_MAX_LENGTH,
            ],
            'sections.*.number' => ['nullable', 'integer', 'min:1', 'max:999',],
            'sections.*.text'   => ['required', 'string', 'max:'.self::SECTION_TEXT_MAX_LENGTH,],
        ];
    }

    // Toutes les règles ont leur message en français, dans le vocabulaire de la chorale (KAN-94) : les messages par défaut
    // de Laravel sont en anglais et citent le nom brut du champ (« The reference field… »)
    public function messages(): array
    {
        return [
            'title.required'           => 'Le titre est obligatoire.',
            'title.string'             => 'Le titre doit être un texte.',
            'title.max'                => 'Le titre ne peut pas dépasser :max caractères.',
            'author.string'            => 'L\'auteur doit être un texte.',
            'author.max'               => 'L\'auteur ne peut pas dépasser :max caractères.',
            'reference.string'         => 'La cote doit être un texte.',
            'reference.max'            => 'La cote ne peut pas dépasser :max caractères.',
            'notes.string'             => 'Les notes doivent être un texte.',
            'notes.max'                => 'Les notes ne peuvent pas dépasser :max caractères.',
            'aliases.array'            => 'Les noms usuels doivent être envoyés sous forme de liste.',
            'aliases.list'             => 'Les noms usuels doivent être envoyés sous forme de liste.',
            'aliases.max'              => 'Un chant ne peut pas avoir plus de :max noms usuels.',
            'aliases.*.required'       => 'Un nom usuel ne peut pas être vide.',
            'aliases.*.string'         => 'Un nom usuel doit être un texte.',
            'aliases.*.max'            => 'Un nom usuel ne peut pas dépasser :max caractères.',
            'category_ids.array'       => 'Les catégories doivent être envoyées sous forme de liste.',
            'category_ids.max'         => 'Un chant ne peut pas avoir plus de :max catégories.',
            'category_ids.*.integer'   => 'Une catégorie est invalide.',
            'category_ids.*.min'       => 'Une catégorie est invalide.',
            'category_ids.*.max'       => 'Une catégorie est invalide.',
            'category_ids.*.distinct'  => 'Une catégorie ne peut pas apparaître deux fois.',
            'category_ids.*.exists'    => 'Cette catégorie n\'existe pas.',
            'links.array'              => 'Les liens doivent être envoyés sous forme de liste.',
            'links.list'               => 'Les liens doivent être envoyés sous forme de liste.',
            'links.max'                => 'Un chant ne peut pas avoir plus de :max liens.',
            'links.*.array'            => 'Un lien est invalide.',
            'links.*.url.required'     => 'L\'adresse du lien est obligatoire.',
            'links.*.url.string'       => 'L\'adresse du lien doit être un texte.',
            'links.*.url.max'          => 'L\'adresse du lien ne peut pas dépasser :max caractères.',
            'links.*.url.url'          => 'Le lien doit être une adresse https (https://…).',
            'links.*.url.distinct'     => 'Ce lien est déjà dans la liste.',
            'mass_setting_id.integer'          => 'La messe chantée est invalide.',
            'mass_setting_id.min'              => 'La messe chantée est invalide.',
            'mass_setting_id.max'              => 'La messe chantée est invalide.',
            'mass_setting_id.exists'           => 'Cette messe chantée n\'existe pas.',
            'libretti.array'                   => 'Les livrets doivent être envoyés sous forme de liste.',
            'libretti.max'                     => 'Un chant ne peut pas être dans plus de :max livrets.',
            'libretti.*.array'                 => 'Un livret est invalide.',
            'libretti.*.libretto_id.required'  => 'Le livret est obligatoire.',
            'libretti.*.libretto_id.integer'   => 'Le livret est invalide.',
            'libretti.*.libretto_id.min'       => 'Le livret est invalide.',
            'libretti.*.libretto_id.max'       => 'Le livret est invalide.',
            'libretti.*.libretto_id.distinct'  => 'Un chant n\'a qu\'une page par livret.',
            'libretti.*.libretto_id.exists'    => 'Ce livret n\'existe pas.',
            'libretti.*.page.required'         => 'La page est obligatoire.',
            'libretti.*.page.integer'          => 'La page doit être un nombre entier.',
            'libretti.*.page.min'              => 'La page doit être comprise entre 1 et 9999.',
            'libretti.*.page.max'              => 'La page doit être comprise entre 1 et 9999.',
            'reference.unique'         => 'Cette cote est déjà utilisée par un autre chant.',
            'sections.required'        => 'Un chant doit avoir au moins une strophe.',
            'sections.min'             => 'Un chant doit avoir au moins une strophe.',
            'sections.array'           => 'Les strophes doivent être envoyées sous forme de liste.',
            'sections.max'             => 'Un chant ne peut pas avoir plus de :max strophes.',
            'sections.*.array'         => 'Une strophe est invalide.',
            'sections.*.text.max'      => 'Le texte d\'une strophe ne peut pas dépasser :max caractères.',
            'sections.*.id.integer'    => 'L\'identifiant de la strophe est invalide.',
            'sections.*.id.distinct'   => 'Une strophe ne peut pas apparaître deux fois dans la liste.',
            'sections.*.id.exists'     => 'Cette strophe n\'appartient pas à ce chant.',
            'sections.*.id.prohibited' => 'Un nouveau chant ne peut pas reprendre une strophe existante.',
            'sections.*.type.required' => 'Le type de la strophe est obligatoire.',
            'sections.*.type.enum'     => 'Le type de la strophe doit être "couplet", "refrain" ou "autre".',
            'sections.*.label.required_if'       => 'Le libellé d\'une strophe « Autre » est obligatoire.',
            'sections.*.label.prohibited_unless' => 'Seule une strophe « Autre » porte un libellé.',
            'sections.*.label.string'            => 'Le libellé de la strophe doit être un texte.',
            'sections.*.label.max'               => 'Le libellé d\'une strophe ne peut pas dépasser :max caractères.',
            'sections.*.number.integer' => 'Le numéro de la strophe doit être un nombre entier.',
            'sections.*.number.min'    => 'Le numéro de la strophe doit être au moins :min.',
            'sections.*.number.max'    => 'Le numéro de la strophe ne peut pas dépasser :max.',
            'sections.*.text.required' => 'Le texte de la strophe est obligatoire.',
            'sections.*.text.string'   => 'Le texte de la strophe est invalide.',
        ];
    }

    /**
     * Présence de `sections` : obligatoire à l'ajout, facultative à la modification (absente ou `null` : sections inchangées).
     *
     * @return list<string>
     */
    abstract protected function sectionsPresenceRules(): array;

    /**
     * Règles de `sections.*.id` : l'identifiant d'une section déjà enregistrée, qui ne peut venir que du cantique modifié.
     *
     * @return list<mixed>
     */
    abstract protected function sectionIdRules(): array;

    /**
     * @return list<int> identifiants des catégories choisies (aucune : liste vide)
     */
    protected function categoryIds(): array
    {
        return array_map(fn (mixed $id) => (int) $id, array_values($this->input('category_ids') ?? []));
    }

    /**
     * @return list<string> adresses des liens (KAN-100), dans l'ordre de saisie (aucune : liste vide)
     */
    protected function linkUrls(): array
    {
        return array_map(fn (array $link) => trim((string) $link['url']), array_values($this->input('links') ?? []));
    }

    protected function massSettingId(): ?int
    {
        $id = $this->input('mass_setting_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return list<string> noms usuels (KAN-98), dans l'ordre de saisie, espaces autour retirés (aucun : liste vide)
     */
    protected function aliases(): array
    {
        return array_map(fn (mixed $alias) => trim((string) $alias), array_values($this->input('aliases') ?? []));
    }

    // Un nom usuel en double, sans tenir compte de la casse ni des accents (« Minuit chrétiens » et « minuit chretiens »),
    // est refusé sur sa seconde occurrence. Comparaison en PHP (`Str::ascii`), comme la recherche du répertoire
    private function distinctAliasRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $index = (int) Str::afterLast($attribute, '.');
            $earlier = array_slice(array_values($this->input('aliases') ?? []), 0, $index);
            $key = fn (mixed $alias) => is_string($alias) ? Str::ascii(Str::lower(trim($alias))) : null;

            if (is_string($value) && in_array($key($value), array_map($key, $earlier), true)) {
                $fail('Ce nom usuel est déjà dans la liste.');
            }
        };
    }

    /**
     * @return array<int, int> page du chant dans chaque livret choisi, par identifiant de livret (aucun : tableau vide)
     */
    protected function librettoPages(): array
    {
        $pages = [];

        foreach (array_values($this->input('libretti') ?? []) as $entry) {
            $pages[(int) $entry['libretto_id']] = (int) $entry['page'];
        }

        return $pages;
    }

    /**
     * @return list<SongSectionDTO>|null null quand la requête ne contient pas de liste de sections
     */
    protected function sections(): ?array
    {
        // `input` et non `validated` : validated() regroupe les sections par règle (celles avec `id` d'abord) et
        // casserait l'ordre de la liste, qui est l'ordre des sections
        $sections = $this->input('sections');

        if ($sections === null) {
            return null;
        }

        return array_map(
            fn (array $section) => new SongSectionDTO(
                id: isset($section['id']) ? (int) $section['id'] : null,
                type: SectionType::from($section['type']),
                number: isset($section['number']) ? (int) $section['number'] : null,
                text: $section['text'],
                label: $section['label'] ?? null,
            ),
            array_values($sections),
        );
    }
}
