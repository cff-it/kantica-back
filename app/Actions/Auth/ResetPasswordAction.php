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
// tout (transaction). Adresse sans compte, jeton faux, expiré ou déjà servi : même réponse, qui ne dit pas si le compte existe.
// KAN-2 : les comptes Google et Facebook liés au compte sont déliés (UserRepository::resetPassword)
readonly class ResetPasswordAction
{
    public const string INVALID_LINK = 'Ce lien de réinitialisation n\'est plus valable : demandez-en un nouveau.';

    public function __construct(
        private UserRepository $users,
    ) {}

    /**
     * @return bool vrai si des comptes Google ou Facebook étaient liés au compte : ils ne le sont plus
     */
    public function __invoke(ResetPasswordDTO $dto): bool
    {
        $unlinked = false;

        // Fonction classique : une fonction fléchée copierait `$unlinked`, et la réponse ne dirait jamais la déliaison
        $status = DB::transaction(function () use ($dto, &$unlinked): string {
            return Password::broker()->reset(
                ['mail' => $dto->mail, 'token' => $dto->token, 'password' => $dto->password,],
                function (User $user, #[\SensitiveParameter] string $password) use (&$unlinked): void {
                    $unlinked = $this->users->resetPassword($user, Hash::make($password));
                },
            );
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => self::INVALID_LINK,]);
        }

        return $unlinked;
    }
}
