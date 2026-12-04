<?php

namespace App\Actions\Auth;

use App\DTOs\Auth\ForgotPasswordDTO;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Password;

// Lien de réinitialisation du mot de passe (KAN-85), par le gestionnaire de Laravel (`passwords.users` de config/auth.php) :
// un jeton aléatoire rangé haché (`password_reset_tokens`), valable 60 minutes, un seul par compte (une nouvelle demande
// remplace le précédent), au plus une demande par minute et par compte. Le résultat (lien envoyé, adresse sans compte,
// demande trop rapprochée) n'est pas rendu : la route répond de même dans les trois cas, et le gestionnaire fait durer
// chaque demande au moins 200 ms (`Timebox`), pour que le temps de réponse ne dise pas non plus si un compte existe. Un compte
// en attente de validation reçoit son lien comme les autres
readonly class SendPasswordResetLinkAction
{
    public function __invoke(ForgotPasswordDTO $dto): void
    {
        Password::broker()->sendResetLink(
            ['mail' => $dto->mail,],
            function (User $user, #[\SensitiveParameter] string $token): void {
                $user->notify(new ResetPasswordNotification($token));
            },
        );
    }
}
