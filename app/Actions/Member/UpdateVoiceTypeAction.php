<?php

namespace App\Actions\Member;

use App\DTOs\Member\VoiceTypeDTO;
use App\Models\Voice;
use App\Repositories\VoiceRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Renommage d'un type de voix par l'admin (KAN-116) : les fiches qui le portent le gardent, sous son nouveau nom. Le type est
// verrouillé avant d'être lu : une suppression simultanée passe avant (404) ou après
readonly class UpdateVoiceTypeAction
{
    public function __construct(private VoiceRepository $voices) {}

    public function __invoke(VoiceTypeDTO $dto): Voice
    {
        try {
            $type = DB::transaction(fn (): Voice => $this->voices->renameType(
                $this->voices->findTypeForUpdate((int) $dto->id),
                $dto->name,
            ));
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : même course que pour l'ajout (CreateVoiceTypeAction)
            if (!$this->voices->isTypeNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce type de voix existe déjà dans ce pupitre.',],]);
        }

        return $this->voices->withMembersCount($type);
    }
}
