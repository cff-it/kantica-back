<?php

namespace App\Repositories;

use App\DTOs\Mass\MassStructureElementDTO;
use App\Models\MassPartType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

// Structure des messes de la chorale (KAN-107) : ses éléments (`mass_part_types`), dans leur ordre
class MassStructureRepository
{
    /**
     * @return Collection<int, MassPartType>
     */
    public function all(): Collection
    {
        return MassPartType::query()->with('category')->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Éléments verrouillés jusqu'à la fin de la transaction : deux enregistrements de la structure passent l'un après l'autre.
     *
     * @return Collection<int, MassPartType>
     */
    public function allForUpdate(): Collection
    {
        return MassPartType::query()->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * La structure devient la liste reçue, dans son ordre : les éléments absents sont retirés (les messes gardent leur copie,
     * `mass_parts.mass_part_type_id` passe à null), les autres mis à jour, les nouveaux créés. Le libellé est unique en base :
     * ceux qui changent passent d'abord par un nom provisoire, pour qu'un échange (« A » devient « B » et « B » devient « A »)
     * ne heurte pas l'index.
     *
     * @param  Collection<int, MassPartType>  $current
     * @param  list<MassStructureElementDTO>  $elements
     */
    public function sync(Collection $current, array $elements): void
    {
        $kept = array_values(array_filter(array_map(fn (MassStructureElementDTO $element) => $element->id, $elements)));
        $byId = $current->keyBy('id');

        MassPartType::query()->whereNotIn('id', $kept)->delete();

        foreach ($elements as $element) {
            $existing = $element->id === null ? null : $byId->get($element->id);

            if ($existing !== null && $existing->name !== $element->label) {
                $existing->forceFill(['name' => '#'.$existing->id.'#'.Str::random(16),])->save();
            }
        }

        foreach ($elements as $index => $element) {
            $attributes = [
                'name'             => $element->label,
                'position'         => $index + 1,
                'kind'             => $element->kind,
                'song_category_id' => $element->categoryId,
                'sunday_only'      => $element->sundayOnly,
                'allows_song'      => $element->allowsSong,
                'allows_text'      => $element->allowsText,
                'reading'          => $element->reading,
            ];
            $existing = $element->id === null ? null : $byId->get($element->id);

            // Sans `reading` dans la requête (écran d'avant KAN-109), un élément existant garde sa lecture du jour
            if (!$element->setsReading && $existing !== null) {
                $attributes['reading'] = $existing->reading;
                $attributes['allows_text'] = $element->allowsText || $existing->reading !== null;
            }

            if ($existing === null) {
                MassPartType::query()->create($attributes);

                continue;
            }

            $existing->forceFill($attributes)->save();
        }
    }
}
