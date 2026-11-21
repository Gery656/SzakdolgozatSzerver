<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Api\ApiTestCase;

/**
 * Flow: register via API -> user is unverified and gets an email -> opening the link verifies the user.
 */
class RegistrationEmailVerificationTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => $hash ?? sha1($user->getEmailForVerification())]
        );
    }

    public function test_registered_user_can_verify_email_with_link_from_the_email(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Teszt Elek',
            'email' => 'teszt.elek@example.com',
            'password1' => 'Password123',
            'password2' => 'Password123',
            'identifier' => 'TESZT01',
        ])->assertCreated();

        $user = User::firstWhere('email', 'teszt.elek@example.com');
        $this->assertFalse($user->hasVerifiedEmail());

        // Take the link from the email that was sent
        $url = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$url) {
            $url = $notification->toMail($user)->actionUrl;

            return true;
        });

        // Not verified yet: login is refused
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])->assertForbidden();

        // Opening the link (no login needed) verifies the user
        $this->get($url)->assertOk()->assertViewIs('verifyPage');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])->assertOk();
    }

    public function test_verification_dispatches_verified_event(): void
    {
        $user = User::factory()->unverified()->create();
        Event::fake([Verified::class]);

        $this->get($this->verificationUrl($user))->assertOk();

        Event::assertDispatched(Verified::class);
    }

    public function test_opening_link_again_keeps_user_verified(): void
    {
        $user = User::factory()->create();
        Event::fake([Verified::class]);

        $this->get($this->verificationUrl($user))->assertOk()->assertViewIs('verifyPage');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Event::assertNotDispatched(Verified::class);
    }

    public function test_link_with_invalid_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user, sha1('wrong-email')))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        // Swap the user id in a validly signed link
        $url = str_replace("/verify-email/{$user->id}/", "/verify-email/{$other->id}/", $this->verificationUrl($user));

        $this->get($url)->assertForbidden();

        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_expired_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user);

        $this->travel(61)->minutes();

        $this->get($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
