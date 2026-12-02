<?php

namespace App\Http\Requests\Song;

use App\DTOs\Song\ListSongsDTO;
use App\Enums\LiturgicalSeason;
use App\Http\Requests\Concerns\ValidatesPage;
use App\Repositories\SongCategoryRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSongsRequest extends FormRequest
{
    use ValidatesPage;

    // L'accès (tout compte validé qui a un rôle) est contrôlé par la Policy sur la route
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100',],
            // Filtre par catégorie (KAN-95, pastilles du répertoire) : les chants qui ont cette catégorie, parmi d'autres
            // 18 chiffres au plus, comme les identifiants des routes : au-delà, `exists` comparerait la valeur à une colonne
            // `bigint` (erreur 500 sous PostgreSQL, revue de la PR)
            'category' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('song_categories', 'id'),],
            // Plusieurs catégories (KAN-102, fenêtre « Filtrer ») : « ou » dans une famille, « et » entre familles (décision
            // du cadrage) ; 20 au plus, comme sur un chant. `category` reste lu (ancien écran), ajouté à la liste
            'categories'   => ['nullable', 'array', 'list', 'max:20', $this->categoriesRule(),],
            'categories.*' => ['integer', 'min:1', 'max:999999999999999999', 'distinct',],
            // Livret choisi au-dessus du répertoire (KAN-96) : ses chants seulement, triés par page
            'libretto' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('libretti', 'id'),],
            // Messe chantée (KAN-99) : ses chants seulement
            'mass_setting' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('mass_settings', 'id'),],
            // « Avec partition » et « Avec vidéo » (KAN-102) : une partition visible, un lien YouTube
            'with_score' => ['nullable', 'boolean',],
            'with_video' => ['nullable', 'boolean',],
            // Suggestions (KAN-108, choix d'un chant pour un élément d'une messe) : la catégorie de l'ordinaire de l'élément
            // et le temps liturgique de la messe ; les chants qui ont les deux viennent d'abord, puis ceux qui ont l'un des
            // deux. Rien n'est retiré de la liste
            'suggest_category' => [
                'nullable', 'integer', 'min:1', 'max:999999999999999999',
                Rule::exists('song_categories', 'id')->where('family', 'ordinary'),
            ],
            'suggest_season' => ['nullable', Rule::enum(LiturgicalSeason::class),],
            'page'   => $this->pageRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'search.max'    => 'La recherche ne doit pas dépasser 100 caractères.',
            'suggest_category.*'  => 'La catégorie de l\'élément n\'existe pas dans l\'ordinaire de la liturgie.',
            'suggest_season.enum' => 'Le temps liturgique doit être l\'Avent, Noël, le Carême, Pâques ou le Temps ordinaire.',
            'category.integer' => 'La catégorie est invalide.',
            'category.min'     => 'La catégorie est invalide.',
            'category.max'     => 'La catégorie est invalide.',
            'category.exists'  => 'Cette catégorie n\'existe pas.',
            'categories.array'      => 'Les catégories doivent être envoyées sous forme de liste.',
            'categories.list'       => 'Les catégories doivent être envoyées sous forme de liste.',
            'categories.max'        => 'On ne peut pas filtrer sur plus de 20 catégories.',
            'categories.*.integer'  => 'Une catégorie choisie est invalide.',
            'categories.*.min'      => 'Une catégorie choisie est invalide.',
            'categories.*.max'      => 'Une catégorie choisie est invalide.',
            'categories.*.distinct' => 'Une catégorie est choisie deux fois.',
            'with_score.boolean'    => 'Le filtre « Avec partition » doit valoir 0 ou 1.',
            'with_video.boolean'    => 'Le filtre « Avec vidéo » doit valoir 0 ou 1.',
            'libretto.integer' => 'Le livret est invalide.',
            'libretto.min'     => 'Le livret est invalide.',
            'libretto.max'     => 'Le livret est invalide.',
            'libretto.exists'  => 'Ce livret n\'existe pas.',
            'mass_setting.integer' => 'La messe chantée est invalide.',
            'mass_setting.min'     => 'La messe chantée est invalide.',
            'mass_setting.max'     => 'La messe chantée est invalide.',
            'mass_setting.exists'  => 'Cette messe chantée n\'existe pas.',
            ...$this->pageMessages(),
        ];
    }

    // Catégories choisies (KAN-102) : toutes existantes, vérifiées en une requête plutôt qu'une par identifiant, et 20 au plus
    // avec l'ancien `category` (revue de la PR). Les identifiants invalides sont laissés aux règles de `categories.*`
    private function categoriesRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (!is_array($value)) {
                return;
            }

            $ids = collect($value)
                ->filter(fn ($id) => is_int($id) || (is_string($id) && preg_match('/^[1-9]\d{0,17}$/', $id) === 1))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if (app(SongCategoryRepository::class)->countExisting($ids->all()) !== $ids->count()) {
                $fail('Une catégorie choisie n\'existe pas.');
            }

            $legacy = $this->input('category');

            if ($ids->push($legacy === null ? null : (int) $legacy)->filter()->unique()->count() > 20) {
                $fail('On ne peut pas filtrer sur plus de 20 catégories.');
            }
        };
    }

    public function toDTO(): ListSongsDTO
    {
        $categoryId = $this->input('category');
        $librettoId = $this->input('libretto');
        $massSettingId = $this->input('mass_setting');

        return new ListSongsDTO(
            search: $this->input('search'),
            page: $this->requestedPage(),
            categoryIds: collect($this->input('categories', []))
                ->push($categoryId)
                ->filter(fn ($id) => $id !== null)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all(),
            librettoId: $librettoId === null ? null : (int) $librettoId,
            massSettingId: $massSettingId === null ? null : (int) $massSettingId,
            withScore: $this->boolean('with_score'),
            withVideo: $this->boolean('with_video'),
            suggestCategoryId: $this->filled('suggest_category') ? $this->integer('suggest_category') : null,
            suggestSeason: $this->filled('suggest_season') ? LiturgicalSeason::from($this->input('suggest_season')) : null,
        );
    }
}
