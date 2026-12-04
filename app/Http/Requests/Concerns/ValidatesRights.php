<?php

namespace App\Http\Requests\Concerns;

use App\Enums\PermissionName;
use Illuminate\Validation\Rule;

/**
 * Liste complète des droits d'un rôle ou d'une commission (KAN-114), `rights` : des noms de PermissionName, chacun une fois ;
 * une liste vide retire tous les droits.
 */
trait ValidatesRights
{
    protected function rightsRules(): array
    {
        return [
            // `present` et non `required` : la liste vide (plus aucun droit) doit passer
            'rights'   => ['present', 'array', 'max:'.count(PermissionName::cases()),],
            'rights.*' => ['string', 'distinct', Rule::enum(PermissionName::class),],
        ];
    }

    protected function rightsMessages(): array
    {
        return [
            'rights.present'    => 'La liste des droits est obligatoire.',
            'rights.array'      => 'La liste des droits doit être un tableau.',
            'rights.max'        => 'Il n\'existe que :max droits.',
            'rights.*.string'   => 'Chaque droit doit être un texte.',
            'rights.*.distinct' => 'Un droit est choisi deux fois.',
            'rights.*.enum'     => 'Ce droit n\'existe pas.',
        ];
    }

    /**
     * @return list<PermissionName>
     */
    protected function rights(): array
    {
        return array_map(fn (string $right) => PermissionName::from($right), array_values($this->validated('rights')));
    }
}
