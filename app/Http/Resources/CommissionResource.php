<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\Commission;
use App\Models\User;
use App\Support\MemberSortKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une commission (KAN-114) : son nom, ses droits (dans l'ordre de PermissionName) et ses membres, triés comme la liste des
 * membres, au format des animateurs d'une messe avec l'UUID de leur fiche.
 *
 * @property Commission $resource
 */
class CommissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->resource->id,
            'name'    => $this->resource->name,
            'rights'  => PermissionName::inOrder($this->resource->permissions->pluck('name')),
            'members' => $this->resource->members
                ->sortBy(fn (User $member) => MemberSortKey::of($member))
                ->values()
                ->map(fn (User $member) => [
                    'id'         => $member->id,
                    'uuid'       => $member->uuid,
                    'first_name' => $member->firstnames->isEmpty() ? null : $member->firstnames->pluck('first_name')->implode(' '),
                    'last_name'  => $member->last_name,
                ])
                ->all(),
        ];
    }
}
