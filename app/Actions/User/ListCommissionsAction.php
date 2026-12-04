<?php

namespace App\Actions\User;

use App\Models\Commission;
use App\Repositories\CommissionRepository;
use Illuminate\Database\Eloquent\Collection;

// Commissions de la chorale (KAN-114), par nom, avec leurs membres et leurs droits : écran « Commissions et droits » (admin)
readonly class ListCommissionsAction
{
    public function __construct(private CommissionRepository $commissions) {}

    /**
     * @return Collection<int, Commission>
     */
    public function __invoke(): Collection
    {
        return $this->commissions->all();
    }
}
