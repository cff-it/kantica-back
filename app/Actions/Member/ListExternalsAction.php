<?php

namespace App\Actions\Member;

use App\DTOs\Member\ExternalListResultDTO;
use App\DTOs\Member\ListExternalsDTO;
use App\Enums\ExternalType;
use App\Models\External;
use App\Repositories\ExternalRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/*
 * Liste des externes (KAN-115), 20 par page, triés par nom puis prénom. Recherche, filtre et pagination sont faits en PHP sur
 * tous les externes (quelques dizaines), comme la liste des membres : la recherche sans casse ni accents est ainsi la même sous
 * PostgreSQL et SQLite.
 */
readonly class ListExternalsAction
{
    private const int PER_PAGE = 20;

    public function __construct(private ExternalRepository $externals) {}

    public function __invoke(ListExternalsDTO $dto): ExternalListResultDTO
    {
        $all = $this->externals->all();

        $matching = $all
            ->when($dto->type !== null, fn (Collection $externals) => $externals->filter(
                fn (External $external) => $external->type === $dto->type,
            ))
            ->when(filled($dto->search), fn (Collection $externals) => $externals->filter(
                fn (External $external) => $this->matches($external, (string) $dto->search),
            ))
            ->values();

        $page = new LengthAwarePaginator(
            $matching->forPage($dto->page, self::PER_PAGE)->values(),
            $matching->count(),
            self::PER_PAGE,
            $dto->page,
            ['path' => Paginator::resolveCurrentPath(),],
        );

        return new ExternalListResultDTO(
            externals: $page->withQueryString(),
            externalsCount: $all->count(),
            typeCounts: $this->typeCounts($all),
        );
    }

    // Tous les mots saisis doivent se retrouver dans le nom ou le prénom (« rakoto elie » trouve « Rakoto Élie »)
    private function matches(External $external, string $search): bool
    {
        $haystack = $this->normalize($external->last_name.' '.$external->first_name);
        $terms = preg_split('/\s+/', $this->normalize($search), -1, PREG_SPLIT_NO_EMPTY);

        return collect($terms)->every(fn (string $term) => str_contains($haystack, $term));
    }

    private function normalize(string $value): string
    {
        return Str::ascii(Str::lower($value));
    }

    /**
     * @param  Collection<int, External>  $all
     * @return list<array{type: string, count: int}>
     */
    private function typeCounts(Collection $all): array
    {
        $counts = $all->countBy(fn (External $external) => $external->type->value);

        return array_map(
            fn (ExternalType $type) => ['type' => $type->value, 'count' => $counts->get($type->value, 0),],
            ExternalType::cases(),
        );
    }
}
