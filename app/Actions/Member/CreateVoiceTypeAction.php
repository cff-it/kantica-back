<?php

namespace App\Actions\Member;

use App\DTOs\Member\VoiceTypeDTO;
use App\Models\Voice;
use App\Repositories\VoiceRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

// Ajout d'un type de voix dans un pupitre par l'admin (KAN-116) : il prend la dernière place de la liste du pupitre
readonly class CreateVoiceTypeAction
{
    public function __construct(private VoiceRepository $voices) {}

    public function __invoke(VoiceTypeDTO $dto): Voice
    {
        $group = $this->voices->findGroupByAbbreviation($dto->voiceGroup->value);

        try {
            return $this->voices->withMembersCount($this->voices->createType($group, $dto->name));
        } catch (UniqueConstraintViolationException $exception) {
            // Filet : le même nom enregistré par une autre requête entre le contrôle de la requête et l'écriture (index unique
            // du nom dans le pupitre). Une autre contrainte unique est relancée telle quelle
            if (!$this->voices->isTypeNameViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => ['Ce type de voix existe déjà dans ce pupitre.',],]);
        }
    }
}
