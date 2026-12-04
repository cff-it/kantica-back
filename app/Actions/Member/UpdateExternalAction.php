<?php

namespace App\Actions\Member;

use App\DTOs\Member\ExternalDTO;
use App\Models\External;
use App\Repositories\ExternalRepository;
use App\Services\ExternalMemberService;
use Illuminate\Support\Facades\DB;

// Modification d'un externe (KAN-115) : toute sa fiche est remplacée. Le membre de rattachement est contrôlé et verrouillé en
// partage, puis l'externe est verrouillé avant d'être lu (une suppression simultanée passe avant, 404, ou après). Le membre
// d'abord : la suppression d'un compte verrouille le compte puis efface le rattachement de ses externes ; dans l'ordre inverse,
// elle et la modification d'un de ces externes s'attendraient l'une l'autre
readonly class UpdateExternalAction
{
    public function __construct(
        private ExternalRepository $externals,
        private ExternalMemberService $members,
    ) {}

    public function __invoke(ExternalDTO $dto): External
    {
        return DB::transaction(function () use ($dto): External {
            $this->members->lock($dto->memberId);
            $external = $this->externals->findByIdForUpdate((int) $dto->id);

            return $this->externals->update($external, $dto);
        });
    }
}
