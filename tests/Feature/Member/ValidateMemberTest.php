<?php

namespace Tests\Feature\Member;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Notifications\AccountValidatedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ValidateMemberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    public function test_a_secretary_can_validate_a_pending_member(): void
    {
        $member = $this->pendingMember();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson("/api/members/{$member->uuid}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', UserStatus::Active->value);

        $this->assertSame(UserStatus::Active, $member->refresh()->status);
        Notification::assertSentTo($member, AccountValidatedNotification::class);
    }

    public function test_an_admin_can_validate_a_pending_member(): void
    {
        $member = $this->pendingMember();
        Sanctum::actingAs($this->userWithRole(RoleName::Admin));

        $this->postJson("/api/members/{$member->uuid}/validate")->assertOk();

        $this->assertSame(UserStatus::Active, $member->refresh()->status);
    }

    public function test_a_member_cannot_validate_an_account(): void
    {
        $member = $this->pendingMember();
        Sanctum::actingAs($this->userWithRole(RoleName::Member));

        $this->postJson("/api/members/{$member->uuid}/validate")->assertForbidden();

        $this->assertSame(UserStatus::Pending, $member->refresh()->status);
        Notification::assertNothingSent();
    }

    public function test_validating_an_active_account_has_no_effect(): void
    {
        $member = User::factory()->create();
        $member->assignRole(RoleName::Member->value);
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson("/api/members/{$member->uuid}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', UserStatus::Active->value);

        Notification::assertNothingSent();
    }

    // Membre ajouté par le bureau sans adresse email (correction du 5 décembre 2026) : son compte est déjà actif, la validation
    // ne change rien et ne notifie personne
    public function test_validating_a_member_added_without_mail_has_no_effect(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $uuid = $this->postJson('/api/members', ['last_name' => 'Rakoto', 'first_name' => 'Hanta',])
            ->assertCreated()
            ->json('data.uuid');

        $this->postJson("/api/members/{$uuid}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', UserStatus::Active->value)
            ->assertJsonPath('data.mail', null);

        Notification::assertNothingSent();
    }

    // Compte en attente sans adresse : aucune route n'en crée (l'inscription exige une adresse), mais sa validation ne doit pas
    // échouer. La notification passe ici par le vrai canal (file synchrone, mails gardés en mémoire) : sans adresse, Laravel
    // n'envoie rien (revue de la PR)
    public function test_validating_a_pending_account_without_mail_sends_no_mail(): void
    {
        Notification::swap(new ChannelManager($this->app));
        $withoutMail = User::factory()->pending()->create(['mail' => null,]);
        $withoutMail->assignRole(RoleName::Member->value);
        $withMail = $this->pendingMember();
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson("/api/members/{$withoutMail->uuid}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', UserStatus::Active->value);

        $this->assertSame(UserStatus::Active, $withoutMail->refresh()->status);
        $this->assertSame([], $this->mailRecipients());

        // Témoin : le compte qui a une adresse reçoit le mail de validation
        $this->postJson("/api/members/{$withMail->uuid}/validate")->assertOk();

        $this->assertSame([$withMail->mail,], $this->mailRecipients());
    }

    public function test_validating_an_unknown_member_returns_404(): void
    {
        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));

        $this->postJson('/api/members/00000000-0000-4000-8000-000000000000/validate')->assertNotFound();
    }

    public function test_a_guest_cannot_validate_an_account(): void
    {
        $member = $this->pendingMember();

        $this->postJson("/api/members/{$member->uuid}/validate")->assertUnauthorized();
    }

    public function test_a_pending_secretary_cannot_validate_an_account(): void
    {
        $member = $this->pendingMember();
        $secretary = User::factory()->pending()->create();
        $secretary->assignRole(RoleName::Bureau->value);
        Sanctum::actingAs($secretary);

        $this->postJson("/api/members/{$member->uuid}/validate")
            ->assertForbidden()
            ->assertJsonPath('code', EnsureAccountIsActive::ERROR_CODE);

        $this->assertSame(UserStatus::Pending, $member->refresh()->status);
    }

    public function test_the_validated_member_gets_access_to_business_routes(): void
    {
        $member = $this->pendingMember();

        Sanctum::actingAs($member);
        $this->getJson('/api/me')->assertOk();
        $this->postJson("/api/members/{$member->uuid}/validate")->assertForbidden();

        Sanctum::actingAs($this->userWithRole(RoleName::Bureau));
        $this->postJson("/api/members/{$member->uuid}/validate")->assertOk();

        Sanctum::actingAs($member->refresh());
        $this->postJson("/api/members/{$member->uuid}/validate")
            ->assertForbidden()
            ->assertJsonMissingPath('code');
    }

    private function pendingMember(): User
    {
        $member = User::factory()->pending()->create();
        $member->assignRole(RoleName::Member->value);

        return $member;
    }

    private function userWithRole(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * Destinataires des mails envoyés (transport `array` des tests).
     *
     * @return list<string>
     */
    private function mailRecipients(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->flatMap(fn ($sent) => array_map(
                fn ($recipient) => $recipient->getAddress(),
                $sent->getEnvelope()->getRecipients(),
            ))
            ->values()
            ->all();
    }
}
