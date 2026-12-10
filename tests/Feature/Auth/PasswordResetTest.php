<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\ResetPasswordAction;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Mot de passe oublié (KAN-85) : demande du lien (`POST /api/password/forgot`), puis nouveau mot de passe
// (`POST /api/password/reset`)
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const string SENT = 'Si un compte existe avec cette adresse, un lien pour choisir un nouveau mot de passe vient d\'y être envoyé.';

    private const string NEW_PASSWORD = 'Nouveau-Chant7';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['kantica.front_url' => 'https://kantica.example']);
    }

    public function test_a_known_address_receives_a_link_to_the_front(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);

        $this->postJson('/api/password/forgot', ['mail' => 'hanta@example.com',])
            ->assertOk()
            ->assertExactJson(['message' => self::SENT,]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $url = $notification->toMail($user)->viewData['url'];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return str_starts_with($url, 'https://kantica.example/reset-password?')
                && $query === ['token' => $notification->token, 'mail' => 'hanta@example.com',]
                && Password::broker()->tokenExists($user, $notification->token);
        });

        // Jeton rangé haché : la base seule ne permet pas de choisir le mot de passe
        $stored = DB::table('password_reset_tokens')->where('email', 'hanta@example.com')->value('token');
        $token = $this->sentToken($user);

        $this->assertNotSame($token, $stored);
        $this->assertTrue(Hash::check($token, $stored));
    }

    public function test_an_unknown_address_gets_the_same_answer_and_nothing_is_sent(): void
    {
        User::factory()->create(['mail' => 'hanta@example.com',]);

        $this->postJson('/api/password/forgot', ['mail' => 'inconnu@example.com',])
            ->assertOk()
            ->assertExactJson(['message' => self::SENT,]);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_a_pending_account_receives_its_link_and_can_choose_a_password(): void
    {
        $user = User::factory()->pending()->unverified()->create(['mail' => 'nouveau@example.com',]);

        $this->postJson('/api/password/forgot', ['mail' => 'nouveau@example.com',])->assertOk();

        $this->postJson('/api/password/reset', $this->resetBody($user, $this->sentToken($user)))->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
    }

    public function test_the_address_is_compared_as_at_login(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);

        // Espaces autour retirés (TrimStrings), casse comparée telle quelle, comme `POST /api/auth/login`. Une minute entre les
        // deux demandes : la seconde n'est pas retenue par la limite d'une demande par minute et par compte
        $this->postJson('/api/password/forgot', ['mail' => '  hanta@example.com  ',])->assertOk();
        $this->travel(61)->seconds();
        $this->postJson('/api/password/forgot', ['mail' => 'HANTA@example.com',])
            ->assertOk()
            ->assertExactJson(['message' => self::SENT,]);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_a_second_request_within_a_minute_sends_nothing_and_a_later_one_replaces_the_link(): void
    {
        // Heure figée sur une seconde pleine : l'heure du lien est enregistrée sans les fractions de seconde. Sans cela, quand
        // la demande et le saut de 59 secondes tombent de part et d'autre d'une seconde, la minute est déjà passée
        $this->freezeSecond();
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);

        $this->postJson('/api/password/forgot', ['mail' => 'hanta@example.com',])->assertOk();
        $first = $this->sentToken($user);

        // Moins d'une minute après : même réponse, aucun nouveau mail, le premier lien reste bon
        $this->travel(59)->seconds();
        $this->postJson('/api/password/forgot', ['mail' => 'hanta@example.com',])
            ->assertOk()
            ->assertExactJson(['message' => self::SENT,]);
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        $this->assertTrue(Password::broker()->tokenExists($user, $first));

        // Ensuite : un nouveau lien, qui remplace le premier
        $this->travel(2)->seconds();
        $this->postJson('/api/password/forgot', ['mail' => 'hanta@example.com',])->assertOk();
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 2);
        $second = $this->sentToken($user);

        $this->assertNotSame($first, $second);
        $this->assertFalse(Password::broker()->tokenExists($user, $first));
        $this->assertTrue(Password::broker()->tokenExists($user, $second));
        $this->assertDatabaseCount('password_reset_tokens', 1);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidForgotRequests(): array
    {
        return [
            'adresse absente'     => [[], 'L\'adresse email est obligatoire.',],
            'adresse vide'        => [['mail' => '',], 'L\'adresse email est obligatoire.',],
            'adresse mal formée'  => [['mail' => 'pas-une-adresse',], 'L\'adresse email n\'est pas valide.',],
            'liste'               => [['mail' => ['hanta@example.com',],], 'L\'adresse email n\'est pas valide.',],
            'adresse trop longue' => [['mail' => str_repeat('a', 250).'@example.com',], 'L\'adresse email ne doit pas dépasser 255 caractères.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidForgotRequests')]
    public function test_an_invalid_address_is_refused(array $body, string $message): void
    {
        $this->postJson('/api/password/forgot', $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mail' => $message,]);

        Notification::assertNothingSent();
    }

    public function test_the_mail_is_queued_encrypted_and_written_in_french(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);
        $notification = new ResetPasswordNotification('jeton-de-test');

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $notification);
        $this->assertSame(['mail',], $notification->via($user));

        $mail = $notification->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Réinitialisez votre mot de passe Kantica', $mail->subject);
        $this->assertStringContainsString('Choisir un nouveau mot de passe', $html);
        $this->assertStringContainsString('Ce lien est valable 60 minutes et ne sert qu\'une fois.', $html);
        $this->assertStringContainsString('https://kantica.example/reset-password?token=jeton-de-test&amp;mail=hanta%40example.com', $html);
        $this->assertStringContainsString('Tous droits réservés.', $html);

        foreach (['All rights reserved', 'Regards', 'Hello', 'trouble clicking',] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_the_link_sets_the_new_password_and_closes_open_sessions(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);
        $user->createToken('telephone');
        $user->createToken('ordinateur');
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/password/reset', $this->resetBody($user, $token))
            ->assertOk()
            ->assertExactJson(['message' => 'Votre mot de passe a été modifié. Vous pouvez vous connecter.',]);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseCount('password_reset_tokens', 0);

        $this->postJson('/api/auth/login', ['mail' => 'hanta@example.com', 'password' => self::NEW_PASSWORD,])->assertOk();
        $this->postJson('/api/auth/login', ['mail' => 'hanta@example.com', 'password' => 'password',])->assertUnauthorized();
    }

    // KAN-2 : le lien du mail prouve que la personne tient la boîte du compte, rien ne dit qui avait lié ses comptes Google et
    // Facebook. Un nouveau mot de passe les délie donc tous : il suffit à reprendre un compte, comme avant les comptes liés
    #[DataProvider('verificationStates')]
    public function test_a_new_password_unlinks_the_google_and_facebook_accounts_and_says_so(bool $verified): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com', 'email_verified_at' => $verified ? now() : null,]);
        $other = User::factory()->create();

        foreach ([[$user, 'google', 'compte-google-de-hanta',], [$user, 'facebook', 'compte-facebook',], [$other, 'google', 'autre-compte-google',],] as [$owner, $provider, $id]) {
            UserSocialAccount::create(['user_id' => $owner->id, 'provider' => $provider, 'provider_user_id' => $id,]);
        }

        $this->postJson('/api/password/reset', $this->resetBody($user, Password::broker()->createToken($user)))
            ->assertOk()
            ->assertExactJson([
                'message' => 'Votre mot de passe a été modifié. Par sécurité, les comptes Google et Facebook liés à votre compte '
                    .'ont été déliés : vous pourrez les lier de nouveau. Vous pouvez vous connecter avec votre mot de passe.',
            ]);

        $this->assertSame(0, $user->socialAccounts()->count());
        // Ceux des autres comptes ne bougent pas
        $this->assertSame(1, $other->socialAccounts()->count());
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function verificationStates(): array
    {
        return ['adresse vérifiée' => [true,], 'adresse jamais vérifiée' => [false,],];
    }

    public function test_a_refused_new_password_unlinks_nothing(): void
    {
        $user = User::factory()->unverified()->create();
        UserSocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'compte-google',]);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/password/reset', $this->resetBody($user, 'faux-jeton'))->assertUnprocessable();
        $this->postJson('/api/password/reset', $this->resetBody($user, $token, 'court'))->assertUnprocessable();

        $this->assertSame(1, $user->socialAccounts()->count());
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    // Le lien du mail prouve que la personne tient la boîte du compte : son adresse est vérifiée (KAN-2)
    public function test_a_new_password_verifies_an_address_never_verified(): void
    {
        $this->freezeSecond();
        $user = User::factory()->unverified()->pending()->create();

        $this->travel(5)->minutes();
        $this->postJson('/api/password/reset', $this->resetBody($user, Password::broker()->createToken($user)))->assertOk();

        $this->assertTrue($user->refresh()->email_verified_at->equalTo(now()));
        // Le compte reste en attente de validation par le bureau
        $this->assertSame(UserStatus::Pending, $user->status);
    }

    public function test_a_new_password_keeps_the_date_of_a_verified_address(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['email_verified_at' => now()->subYear(),]);
        $verifiedAt = $user->email_verified_at;

        $this->postJson('/api/password/reset', $this->resetBody($user, Password::broker()->createToken($user)))->assertOk();

        $this->assertTrue($user->refresh()->email_verified_at->equalTo($verifiedAt));
    }

    public function test_a_link_serves_only_once(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/password/reset', $this->resetBody($user, $token))->assertOk();

        $this->postJson('/api/password/reset', $this->resetBody($user, $token, 'Autre-Chant8'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => ResetPasswordAction::INVALID_LINK,]);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
    }

    public function test_a_link_is_valid_for_60_minutes(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(59)->minutes();

        $this->postJson('/api/password/reset', $this->resetBody($user, $token))->assertOk();
    }

    public function test_an_expired_link_is_refused(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(61)->minutes();

        $this->postJson('/api/password/reset', $this->resetBody($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => ResetPasswordAction::INVALID_LINK,]);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_a_wrong_token_or_an_unknown_address_gets_the_same_refusal(): void
    {
        $user = User::factory()->create(['mail' => 'hanta@example.com',]);
        $other = User::factory()->create(['mail' => 'feno@example.com',]);
        $token = Password::broker()->createToken($user);
        $otherToken = Password::broker()->createToken($other);

        $attempts = [
            'jeton faux'              => ['mail' => 'hanta@example.com', 'token' => str_repeat('a', 64),],
            'jeton d\'un autre compte' => ['mail' => 'hanta@example.com', 'token' => $otherToken,],
            'adresse sans compte'     => ['mail' => 'inconnu@example.com', 'token' => $token,],
        ];

        foreach ($attempts as $link) {
            $this->postJson('/api/password/reset', [...$link, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,])
                ->assertUnprocessable()
                ->assertExactJson([
                    'message' => ResetPasswordAction::INVALID_LINK,
                    'errors'  => ['token' => [ResetPasswordAction::INVALID_LINK,],],
                ]);
        }

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
        $this->assertTrue(Hash::check('password', $other->refresh()->password));
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPasswords(): array
    {
        return [
            'absent'                => [['password' => null, 'password_confirmation' => null,], 'Le mot de passe est obligatoire.',],
            'trop court'            => [['password' => 'Chant1!', 'password_confirmation' => 'Chant1!',], 'Le mot de passe doit contenir au moins 8 caractères.',],
            'sans confirmation'     => [['password' => self::NEW_PASSWORD, 'password_confirmation' => null,], 'La confirmation du mot de passe ne correspond pas.',],
            'confirmation autre'    => [['password' => self::NEW_PASSWORD, 'password_confirmation' => 'Nouveau-Chant8',], 'La confirmation du mot de passe ne correspond pas.',],
            'sans majuscule'        => [['password' => 'nouveau-chant7', 'password_confirmation' => 'nouveau-chant7',], 'Le mot de passe doit contenir au moins une majuscule et une minuscule.',],
            'sans chiffre'          => [['password' => 'Nouveau-Chant', 'password_confirmation' => 'Nouveau-Chant',], 'Le mot de passe doit contenir au moins un chiffre.',],
            'sans caractère spécial' => [['password' => 'NouveauChant7', 'password_confirmation' => 'NouveauChant7',], 'Le mot de passe doit contenir au moins un caractère spécial.',],
        ];
    }

    /**
     * @param  array<string, mixed>  $password
     */
    #[DataProvider('invalidPasswords')]
    public function test_a_password_refused_at_registration_is_refused_and_the_link_stays_valid(array $password, string $message): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/password/reset', [...$this->resetBody($user, $token), ...$password,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => $message,]);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));

        // Le lien sert encore : la personne corrige sa saisie
        $this->postJson('/api/password/reset', $this->resetBody($user, $token))->assertOk();
    }

    public function test_a_link_with_missing_parts_is_refused(): void
    {
        $user = User::factory()->create();
        $message = 'Ce lien de réinitialisation n\'est pas valide : demandez-en un nouveau.';

        $this->postJson('/api/password/reset', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mail' => $message, 'token' => $message,]);

        $this->postJson('/api/password/reset', [...$this->resetBody($user, 'jeton'), 'mail' => 'pas-une-adresse', 'token' => ['jeton',],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mail' => $message, 'token' => $message,]);
    }

    public function test_each_route_has_its_own_rate_limit(): void
    {
        // Saisies refusées par la validation : rapides, et comptées comme les autres
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/register', [])->assertUnprocessable();
        }

        $this->postJson('/api/register', [])->assertTooManyRequests();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/password/forgot', [])->assertUnprocessable();
        }

        $this->postJson('/api/password/forgot', [])->assertTooManyRequests();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/password/reset', [])->assertUnprocessable();
        }

        $this->postJson('/api/password/reset', [])->assertTooManyRequests();

        // Une minute plus tard, la demande repart
        $this->travel(61)->seconds();
        $this->postJson('/api/password/forgot', [])->assertUnprocessable();
    }

    public function test_the_token_table_has_the_column_laravel_expects(): void
    {
        $migration = require database_path('migrations/2026_12_05_000001_rename_mail_to_email_in_password_reset_tokens.php');

        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'email'));
        $this->assertFalse(Schema::hasColumn('password_reset_tokens', 'mail'));

        $migration->down();
        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'mail'));
        $this->assertFalse(Schema::hasColumn('password_reset_tokens', 'email'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'email'));
    }

    /**
     * @return array<string, string>
     */
    private function resetBody(User $user, string $token, string $password = self::NEW_PASSWORD): array
    {
        return [
            'mail'                  => $user->mail,
            'token'                 => $token,
            'password'              => $password,
            'password_confirmation' => $password,
        ];
    }

    // Jeton du dernier mail envoyé au compte
    private function sentToken(User $user): string
    {
        return Notification::sent($user, ResetPasswordNotification::class)->last()->token;
    }
}
