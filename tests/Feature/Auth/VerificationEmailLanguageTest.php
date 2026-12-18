<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class VerificationEmailLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_verification_email_is_in_azerbaijani(): void
    {
        $this->assertSame('az', app()->getLocale());
        $user = User::factory()->unverified()->create(['email' => 'yeni@example.com']);

        $user->sendEmailVerificationNotification();

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        /** @var Email $email */
        $email = $messages[0]->getOriginalMessage();
        $html = html_entity_decode((string) $email->getHtmlBody(), ENT_QUOTES);
        $text = (string) $email->getTextBody();

        $this->assertSame('E-poçt ünvanınızı təsdiqləyin', $email->getSubject());
        foreach ([$html, $text] as $body) {
            $this->assertStringContainsString('Salam!', $body);
            $this->assertStringContainsString('E-poçt ünvanınızı təsdiqləmək üçün aşağıdakı düyməyə klikləyin.', $body);
            $this->assertStringContainsString('E-poçtu təsdiqlə', $body);
            $this->assertStringContainsString('Hörmətlə,', $body);
            $this->assertStringContainsString('"E-poçtu təsdiqlə" düyməsi işləmirsə', $body);
            $this->assertStringNotContainsString('Verify Email Address', $body);
        }
        $this->assertStringContainsString('/email/verify/'.$user->id.'/', $html);

        // The app's own locale is untouched.
        $this->assertSame('az', app()->getLocale());
    }
}
