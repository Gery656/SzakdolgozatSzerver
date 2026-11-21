<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class EmailVerificationNotificationApiTest extends ApiTestCase
{
    private const URI = '/api/email/verification-notification';

    public function test_sends_verification_email_to_unverified_user(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson(self::URI, ['email' => $user->email])
            ->assertStatus(202)
            ->assertExactJson(['status' => 'success']);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_lookup_is_case_insensitive(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson(self::URI, ['email' => Str::upper($user->email)])->assertStatus(202);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_does_not_send_to_already_verified_user(): void
    {
        $user = User::factory()->create();

        $this->postJson(self::URI, ['email' => $user->email])
            ->assertStatus(202)
            ->assertExactJson(['status' => 'success']);

        Notification::assertNothingSent();
    }

    public function test_unknown_email_gets_the_same_response(): void
    {
        $this->postJson(self::URI, ['email' => 'nobody@example.com'])
            ->assertStatus(202)
            ->assertExactJson(['status' => 'success']);

        Notification::assertNothingSent();
    }

    public function test_validation(): void
    {
        $this->postJson(self::URI, ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_is_throttled_after_six_requests_per_minute(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson(self::URI, ['email' => 'nobody@example.com'])->assertStatus(202);
        }

        $this->postJson(self::URI, ['email' => 'nobody@example.com'])->assertTooManyRequests();
    }
}
