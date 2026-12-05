<?php

namespace App\Http\Controllers;

use App\Actions\Event\ListMyDuesAction;
use App\DTOs\Event\MyDuesDTO;
use App\Http\Resources\MyDuesResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// « Mes cotisations » (KAN-120) : celles du compte connecté, aucun identifiant de membre dans l'adresse. `meta` : ce qu'il
// lui reste à payer et le trop-perçu à lui rendre, tous événements confondus
class MyDuesController extends Controller
{
    public function index(Request $request, ListMyDuesAction $list): AnonymousResourceCollection
    {
        $dues = $list((int) $request->user()->id);

        return MyDuesResource::collection($dues)->additional(['meta' => [
            'remaining' => array_sum(array_map(fn (MyDuesDTO $item) => $item->situation->remaining(), $dues)),
            'overpaid'  => array_sum(array_map(fn (MyDuesDTO $item) => $item->situation->overpaid(), $dues)),
        ],]);
    }
}
