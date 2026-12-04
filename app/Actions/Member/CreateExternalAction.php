<?php

namespace App\Actions\Member;

use App\DTOs\Member\ExternalDTO;
use App\Models\External;
use App\Repositories\ExternalRepository;
use App\Services\ExternalMemberService;
use Illuminate\Support\Facades\DB;

// Ajout d'un externe (KAN-115) par qui gère les membres. Le membre de rattachement est contrôlé et verrouillé en partage dans
// la même transaction (ExternalMemberService)
readonly class CreateExternalAction
{
    public function __construct(
        private ExternalRepository $externals,
        private ExternalMemberService $members,
    ) {}

    public function __invoke(ExternalDTO $dto): External
    {
        return DB::transaction(function () use ($dto): External {
            $this->members->lock($dto->memberId);

            return $this->externals->create($dto);
        });
    }
}
