<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\ResetPasswordDTO;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

// Nouveau mot de passe depuis le lien reçu par mail (KAN-85). Le gestionnaire de Laravel vérifie le jeton (haché, 60 minutes),
// puis le retire : le lien ne sert qu'une fois. Mot de passe, jetons de connexion et jeton du lien changent ensemble, ou pas du
// tout (transaction). Adresse sans compte, jeton faux, expiré ou déjà servi : même réponse, qui ne dit pas si le compte existe
readonly class ResetPasswordAction
{
    public const string INVALID_LINK = 'Ce lien de réinitialisation n\'est plus valable : demandez-en un nouveau.';

    public function __construct(
        private UserRepository $users,
    ) {}

    public function __invoke(ResetPasswordDTO $dto): void
    {
        $status = DB::transaction(fn (): string => Password::broker()->reset(
            ['mail' => $dto->mail, 'token' => $dto->token, 'password' => $dto->password,],
            function (User $user, #[\SensitiveParameter] string $password): void {
                $this->users->resetPassword($user, Hash::make($password));
            },
        ));

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => self::INVALID_LINK,]);
        }
    }
}
