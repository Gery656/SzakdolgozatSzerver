<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;

class AuthApiTest extends ApiTestCase
{
    private function registrationData(array $overrides = []): array
    {
        return [
            'name' => 'Teszt Elek',
            'email' => 'Teszt.Elek@example.com',
            'password1' => 'Password123',
            'password2' => 'Password123',
            'identifier' => 'TESZT01',
            ...$overrides,
        ];
    }

    // ---- register ----

    public function test_user_can_register(): void
    {
        $this->postJson('/api/register', $this->registrationData())
            ->assertCreated()
            ->assertJsonPath('email', 'teszt.elek@example.com')
            ->assertJsonPath('identifier', 'TESZT01')
            ->assertJsonMissingPath('password');

        $user = User::where('email', 'teszt.elek@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('Password123', $user->password));
        $this->assertNull($user->email_verified_at);
    }

    public function test_registration_sends_verification_email(): void
    {
        $this->postJson('/api/register', $this->registrationData())->assertCreated();

        Notification::assertSentTo(User::firstWhere('identifier', 'TESZT01'), VerifyEmail::class);
    }

    public static function invalidRegistrations(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'missing email' => [['email' => null], 'email'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'short password' => [['password1' => 'Pa1', 'password2' => 'Pa1'], 'password1'],
            'password without number' => [['password1' => 'Password', 'password2' => 'Password'], 'password1'],
            'password without uppercase' => [['password1' => 'password123', 'password2' => 'password123'], 'password1'],
            'passwords differ' => [['password2' => 'Password124'], 'password2'],
            'missing identifier' => [['identifier' => null], 'identifier'],
            'identifier too short' => [['identifier' => 'abc'], 'identifier'],
            'identifier too long' => [['identifier' => str_repeat('a', 21)], 'identifier'],
        ];
    }

    #[DataProvider('invalidRegistrations')]
    public function test_registration_validation(array $overrides, string $errorField): void
    {
        $this->postJson('/api/register', $this->registrationData($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorField);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_fails_with_taken_email(): void
    {
        User::factory()->create(['email' => 'teszt.elek@example.com']);

        $this->postJson('/api/register', $this->registrationData(['email' => 'teszt.elek@example.com']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_registration_fails_with_taken_identifier(): void
    {
        User::factory()->create(['identifier' => 'TESZT01']);

        $this->postJson('/api/register', $this->registrationData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    // ---- login ----

    public function test_user_can_login_and_receives_a_token(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email']])
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.password');

        $token = PersonalAccessToken::findToken($response->json('token'));
        $this->assertNotNull($token);
        $this->assertTrue($token->tokenable->is($user));
        $this->assertTrue($token->expires_at->isFuture());
    }

    public function test_login_email_is_case_insensitive(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => Str::upper($user->email), 'password' => 'password'])
            ->assertOk();
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertJsonStructure(['error']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_fails_with_unknown_email(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnauthorized();
    }

    public function test_login_is_forbidden_until_email_is_verified(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_validation(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    // ---- logout ----

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth')->plainTextToken;
        $otherToken = $user->createToken('auth')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/logout')->assertNoContent();

        $this->assertNull(PersonalAccessToken::findToken($token));
        $this->assertNotNull(PersonalAccessToken::findToken($otherToken));
    }

    public function test_token_cannot_be_used_after_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_logout_from_everywhere_revokes_all_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('auth')->plainTextToken;
        $user->createToken('auth');
        $otherUsersToken = User::factory()->create()->createToken('auth')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/logout/all')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull(PersonalAccessToken::findToken($otherUsersToken));
    }
}
