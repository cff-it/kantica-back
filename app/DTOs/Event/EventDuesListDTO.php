<?php

namespace App\DTOs\Event;

use App\Support\DuesSituation;

// Tableau des cotisations d'un événement (KAN-120) : le montant par personne, les lignes et les totaux (dû, encaissé, reste
// à encaisser, trop-perçu), avec le nombre de personnes qui doivent encore et de celles qui sont à jour
class EventDuesListDTO
{
    /**
     * @param  list<DuesRowDTO>  $rows
     */
    public function __construct(
        public readonly ?int $duesAmount,
        public readonly array $rows,
    ) {}

    /**
     * @return array{due: int, paid: int, remaining: int, overpaid: int, owing_count: int, settled_count: int}
     */
    public function totals(): array
    {
        $situations = array_map(fn (DuesRowDTO $row) => $row->situation, $this->rows);

        return [
            'due'           => array_sum(array_map(fn (DuesSituation $situation) => $situation->due, $situations)),
            'paid'          => array_sum(array_map(fn (DuesSituation $situation) => $situation->paid, $situations)),
            'remaining'     => array_sum(array_map(fn (DuesSituation $situation) => $situation->remaining(), $situations)),
            'overpaid'      => array_sum(array_map(fn (DuesSituation $situation) => $situation->overpaid(), $situations)),
            'owing_count'   => count(array_filter($situations, fn (DuesSituation $situation) => $situation->remaining() > 0)),
            'settled_count' => count(array_filter(
                $situations,
                fn (DuesSituation $situation) => $situation->due > 0 && $situation->remaining() === 0,
            )),
        ];
    }
}
