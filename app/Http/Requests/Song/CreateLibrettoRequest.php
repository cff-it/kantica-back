<?php

namespace App\Http\Requests\Song;

use App\Models\Libretto;

class CreateLibrettoRequest extends LibrettoRequest
{
    // Second contrôle du rôle (admin, LibrettoPolicy::create), après celui de la route
    public function authorize(): bool
    {
        return $this->user()->can('create', Libretto::class);
    }

    protected function librettoIdToIgnore(): ?int
    {
        return null;
    }
}
