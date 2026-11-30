<?php

namespace App\Http\Controllers;

use App\Actions\Ranking\GetAnimationRankingAction;
use App\Actions\Ranking\GetAttendanceRankingAction;
use App\Http\Resources\RankingResource;

// Classements (KAN-3, KAN-26) : lecture seule, pour les trois rôles (porte `view-rankings` sur la route)
class RankingController extends Controller
{
    // Top 7 de la présence (US-13)
    public function attendance(GetAttendanceRankingAction $action): RankingResource
    {
        return RankingResource::make($action());
    }

    // Top 3 de l'animation (US-14)
    public function animation(GetAnimationRankingAction $action): RankingResource
    {
        return RankingResource::make($action());
    }
}
