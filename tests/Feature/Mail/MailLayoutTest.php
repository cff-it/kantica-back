<?php

namespace Tests\Feature\Mail;

use App\Mail\MemberInvitationMail;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

// Gabarit commun des mails Markdown (resources/views/vendor/mail/{html,text}/message.blade.php, KAN-85)
class MailLayoutTest extends TestCase
{
    public function test_the_footer_is_in_french_in_both_versions(): void
    {
        Mail::to('member@example.com')->send(new MemberInvitationMail('Hanta', 'member@example.com', 'Secret123'));

        $email = $this->sentEmail();

        foreach ([$email->getHtmlBody(), $email->getTextBody(),] as $body) {
            $this->assertStringContainsString('Tous droits réservés.', $body);
            $this->assertStringNotContainsString('All rights reserved', $body);
        }
    }

    public function test_the_logo_links_to_the_front_and_not_to_the_api(): void
    {
        config(['app.url' => 'https://api.kantica.example', 'kantica.front_url' => 'https://kantica.example',]);

        Mail::to('member@example.com')->send(new MemberInvitationMail('Hanta', 'member@example.com', 'Secret123'));

        $email = $this->sentEmail();

        $this->assertStringContainsString('<a href="https://kantica.example"', $email->getHtmlBody());
        $this->assertStringContainsString('https://kantica.example', $email->getTextBody());
        $this->assertStringNotContainsString('api.kantica.example', $email->getHtmlBody().$email->getTextBody());
    }

    private function sentEmail(): Email
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }
}
