<?php

namespace App\Http\Controllers;

use App\Actions\Mass\ListMassStructureAction;
use App\Actions\Mass\UpdateMassStructureAction;
use App\Http\Requests\Mass\UpdateMassStructureRequest;
use App\Http\Resources\MassStructureElementResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Structure des messes de la chorale (KAN-107) : lue par les trois rôles, réglée par l'admin et la secrétaire
class MassStructureController extends Controller
{
    public function index(ListMassStructureAction $action): AnonymousResourceCollection
    {
        return MassStructureElementResource::collection($action());
    }

    // La liste complète, dans l'ordre ; la réponse est la structure enregistrée
    public function update(UpdateMassStructureRequest $request, UpdateMassStructureAction $action): AnonymousResourceCollection
    {
        return MassStructureElementResource::collection($action($request->toDTOs()));
    }
}
