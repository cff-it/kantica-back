<?php

namespace App\Actions\Mass;

use App\DTOs\Mass\MassStructureElementDTO;
use App\Models\MassPartType;
use App\Repositories\MassStructureRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Structure des messes (KAN-107, « Réglages des messes », admin et secrétaire) : la liste complète, enregistrée d'un coup. Les
// éléments sont verrouillés avant d'être relus : deux enregistrements simultanés passent l'un après l'autre. Un élément retiré
// entre la validation et ce verrou donne un 422 plutôt qu'une recréation silencieuse. Les messes existantes ne changent pas :
// chacune garde sa copie des éléments ; seules les nouvelles messes suivent la structure
readonly class UpdateMassStructureAction
{
    public function __construct(private MassStructureRepository $structure) {}

    /**
     * @param  list<MassStructureElementDTO>  $elements
     * @return Collection<int, MassPartType>
     */
    public function __invoke(array $elements): Collection
    {
        DB::transaction(function () use ($elements) {
            $current = $this->structure->allForUpdate();
            $ids = $current->pluck('id')->all();

            foreach ($elements as $index => $element) {
                if ($element->id !== null && !in_array($element->id, $ids, true)) {
                    throw ValidationException::withMessages([
                        "elements.{$index}.id" => 'Cet élément vient d\'être retiré de la structure : rechargez la page.',
                    ]);
                }
            }

            $this->structure->sync($current, $elements);
        });

        return $this->structure->all();
    }
}
