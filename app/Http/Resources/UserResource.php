<?php

namespace App\Http\Resources;

use App\Models\Commission;
use App\Models\External;
use App\Support\ExternalSortKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            // Désigne le compte dans les adresses (`/members/{uuid}`, `/users/{uuid}`, KAN-113)
            'uuid'           => $this->uuid,
            'mail'           => $this->mail,
            'last_name'      => $this->last_name,
            'nick_name'      => $this->nick_name,
            'status'         => $this->status?->value,
            'email_verified' => $this->email_verified_at !== null,
            'firstnames' => $this->whenLoaded('firstnames', fn () => $this->firstnames->map(fn ($f) => [
                'first_name' => $f->first_name,
                'order'      => $f->order,
                'default'    => $f->default,
            ])),
            'roles'      => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            // Commissions du compte (KAN-114), par nom : fiche d'un membre
            'commissions' => $this->whenLoaded('commissions', fn () => $this->commissions
                ->sortBy(fn (Commission $commission) => [Str::ascii(Str::lower($commission->name)), $commission->id,])
                ->values()
                ->map(fn (Commission $commission) => ['id' => $commission->id, 'name' => $commission->name,])
                ->all()),
            // Externes rattachés au membre (KAN-115), par nom puis prénom : fiche d'un membre
            'externals' => $this->whenLoaded('externals', fn () => $this->externals
                ->sortBy(fn (External $external) => ExternalSortKey::of($external))
                ->values()
                ->map(fn (External $external) => [
                    'id'         => $external->id,
                    'last_name'  => $external->last_name,
                    'first_name' => $external->first_name,
                    'type'       => $external->type->value,
                    'phone'      => $external->phone,
                ])
                ->all()),
            // Fiche de recensement (même format que GET /api/me/profile)
            'profile'    => $this->when(
                $this->relationLoaded('profile') && $this->relationLoaded('firstnames'),
                fn () => MemberProfileResource::make($this->resource),
            ),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
