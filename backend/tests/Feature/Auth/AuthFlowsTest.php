<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Feature coverage for the auth flows: registration -> verification,
 * forgot/reset password, and Telegram login/linking.
 *
 * Runs on SQLite :memory: with the array mail driver (see phpunit.xml),
 * so no external database or mail infrastructure is required.
 */
class AuthFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['services.telegram.bot_token' => 'test-bot-token']);
    }

    /**
     * Build a correctly signed Telegram widget payload (same algorithm as
     * TelegramVerificationService) for the configured test bot token.
     */
    private function telegramPayload(array $overrides = []): array
    {
        $params = array_merge([
            'id' => '987654321',
            'first_name' => 'Tg',
            'username' => 'tguser',
            'photo_url' => 'https://t.me/i/u.jpg',
            'auth_date' => (string) time(),
        ], $overrides);

        ksort($params);
        $check = implode("\n", array_map(fn ($k) => "{$k}={$params[$k]}", array_keys($params)));
        $params['hash'] = hash_hmac('sha256', $check, hash('sha256', 'test-bot-token'));

        return $params;
    }

    private function validRegistration(): array
    {
        return [
            'name' => 'Test Student',
            'email' => 'student@example.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
        ];
    }

    // ------------------------------------------------------------------
    // Registration + email verification
    // ------------------------------------------------------------------

    public function test_registration_creates_unverified_user_and_sends_verification_email(): void
    {
        $this->postJson('/api/v1/register', $this->validRegistration())->assertCreated();

        $user = User::where('email', 'student@example.test')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at, 'New accounts must start unverified');

        Notification::assertSentTo($user, \App\Notifications\Auth\VerifyEmail::class);
    }

    public function test_duplicate_email_registration_is_rejected(): void
    {
        User::factory()->create(['email' => 'student@example.test']);

        $this->postJson('/api/v1/register', $this->validRegistration())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_invalid_email_registration_is_rejected(): void
    {
        $this->postJson('/api/v1/register', array_merge($this->validRegistration(), ['email' => 'not-an-email']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_weak_password_registration_is_rejected(): void
    {
        $this->postJson('/api/v1/register', array_merge($this->validRegistration(), [
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_verification_link_verifies_and_is_idempotent_on_reuse(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $notification = new \App\Notifications\Auth\VerifyEmail();
        $url = $notification->toMail($user)->actionUrl;
        $this->assertNotNull($url, 'Verification mail must carry a signed action URL');

        $this->get($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at, 'Valid link must verify the email');

        // Reuse: idempotent success, no error, no state change.
        $this->get($url)->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_verification_rejects_hash_bound_to_a_different_email(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $url = URL::temporarySignedRoute(
            'auth.email.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('someone-else@example.test')]
        );

        $this->get($url)->assertStatus(400);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_rejects_expired_link(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $url = URL::temporarySignedRoute(
            'auth.email.verify',
            now()->subMinutes(120),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->get($url)->assertStatus(403);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_verification_is_rate_limited(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user, 'sanctum');

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/email/verification-notification')->assertOk();
        }

        $this->postJson('/api/v1/auth/email/verification-notification')->assertStatus(429);
    }

    public function test_resend_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/email/verification-notification')->assertStatus(401);
    }

    // ------------------------------------------------------------------
    // Forgot / reset password
    // ------------------------------------------------------------------

    public function test_forgot_password_returns_generic_response_for_unknown_email(): void
    {
        $this->postJson('/api/v1/forgot-password', ['email' => 'ghost@example.test'])
            ->assertOk()
            ->assertJsonFragment(['message' => 'If an account exists for that email, a reset link has been sent.']);
    }

    public function test_forgot_password_sends_broker_reset_notification_for_known_email(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_with_valid_token_sets_new_password(): void
    {
        $user = User::factory()->create();
        $oldHash = $user->password;
        $plainToken = null;

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$plainToken) {
                $plainToken = $notification->token;
                return true;
            }
        );
        $this->assertNotNull($plainToken);

        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'N3wPassword!',
            'password_confirmation' => 'N3wPassword!',
        ])->assertOk();

        $fresh = $user->fresh();
        $this->assertNotSame($oldHash, $fresh->password);
        $this->assertTrue(app('hash')->check('N3wPassword!', $fresh->password));
    }

    public function test_password_reset_with_invalid_token_fails(): void
    {
        $user = User::factory()->create();
        $originalHash = $user->password;

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);

        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => 'definitely-not-a-real-token',
            'password' => 'N3wPassword!',
            'password_confirmation' => 'N3wPassword!',
        ])->assertStatus(400);

        $this->assertSame($originalHash, $user->fresh()->password, 'Password must be unchanged on invalid token');
    }

    public function test_reset_token_cannot_be_reused(): void
    {
        $user = User::factory()->create();
        $plainToken = null;

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$plainToken) {
                $plainToken = $notification->token;
                return true;
            }
        );

        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'N3wPassword!',
            'password_confirmation' => 'N3wPassword!',
        ])->assertOk();

        // Second use must fail: the broker deletes the record on success.
        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'An0therPassword!',
            'password_confirmation' => 'An0therPassword!',
        ])->assertStatus(400);
    }

    public function test_password_reset_does_not_verify_email(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $plainToken = null;

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$plainToken) {
                $plainToken = $notification->token;
                return true;
            }
        );

        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'N3wPassword!',
            'password_confirmation' => 'N3wPassword!',
        ])->assertOk();

        $this->assertNull(
            $user->fresh()->email_verified_at,
            'Password reset must NOT verify the email — independent operations'
        );
    }

    public function test_password_reset_revokes_existing_session_tokens(): void
    {
        $user = User::factory()->create();
        $sessionToken = $user->createToken('before-reset')->plainTextToken;
        $plainToken = null;

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$plainToken) {
                $plainToken = $notification->token;
                return true;
            }
        );

        $this->postJson('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'N3wPassword!',
            'password_confirmation' => 'N3wPassword!',
        ])->assertOk();

        $this->withToken($sessionToken)->getJson('/api/v1/profile')->assertStatus(401);
    }

    public function test_forgot_password_requires_email_field(): void
    {
        $this->postJson('/api/v1/forgot-password', [])->assertStatus(422);
    }

    // ------------------------------------------------------------------
    // Telegram login + linking
    // ------------------------------------------------------------------

    public function test_telegram_login_rejects_tampered_payload(): void
    {
        $payload = $this->telegramPayload();
        $payload['first_name'] = 'Evil'; // tamper AFTER signing, keep original hash

        $this->postJson('/api/v1/auth/telegram', ['telegram' => $payload])->assertStatus(401);
    }

    public function test_telegram_login_rejects_expired_payload(): void
    {
        $payload = $this->telegramPayload(['auth_date' => (string) now()->subDays(3)->timestamp]);

        $this->postJson('/api/v1/auth/telegram', ['telegram' => $payload])->assertStatus(401);
    }

    public function test_telegram_login_rejects_payload_missing_required_fields(): void
    {
        $payload = $this->telegramPayload();
        unset($payload['auth_date'], $payload['hash']);

        $this->postJson('/api/v1/auth/telegram', ['telegram' => $payload])->assertStatus(401);
    }

    public function test_telegram_login_of_unknown_identity_does_not_create_account(): void
    {
        $payload = $this->telegramPayload(['id' => '111222333']);

        $this->postJson('/api/v1/auth/telegram', ['telegram' => $payload])
            ->assertOk()
            ->assertJsonPath('telegram_known', false);

        $this->assertDatabaseMissing('telegram_accounts', ['telegram_user_id' => '111222333']);
        $this->assertSame(0, User::count(), 'No Ofijan account may be auto-created');
    }

    public function test_telegram_login_authenticates_linked_user(): void
    {
        $user = User::factory()->create();
        TelegramAccount::create([
            'user_id' => $user->id,
            'telegram_user_id' => '987654321',
            'telegram_username' => 'tguser',
            'linked_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/telegram', ['telegram' => $this->telegramPayload()]);

        $response->assertOk()
            ->assertJsonPath('telegram_known', true)
            ->assertJsonStructure(['token', 'user']);

        $this->assertSame($user->id, $response->json('user.id'));
    }

    public function test_telegram_login_is_blocked_for_privileged_roles(): void
    {
        $adminRole = Role::where('slug', 'admin')->first() ?? Role::create(['name' => 'Administrator', 'slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        TelegramAccount::create([
            'user_id' => $admin->id,
            'telegram_user_id' => '555000111',
            'linked_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/telegram', ['telegram' => $this->telegramPayload(['id' => '555000111'])])
            ->assertStatus(403);
    }

    public function test_telegram_linking_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/telegram/link', ['telegram' => $this->telegramPayload()])
            ->assertStatus(401);
    }

    public function test_verified_user_can_link_telegram_identity(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $payload = $this->telegramPayload(['id' => '777888999']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/telegram/link', ['telegram' => $payload])
            ->assertOk();

        $this->assertDatabaseHas('telegram_accounts', [
            'user_id' => $user->id,
            'telegram_user_id' => '777888999',
        ]);
    }

    public function test_unverified_user_without_google_is_gated_from_linking(): void
    {
        $user = User::factory()->create(['email_verified_at' => null, 'google_id' => null]);
        $payload = $this->telegramPayload(['id' => '777888999']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/auth/telegram/link', ['telegram' => $payload])
            ->assertStatus(403);

        $this->assertDatabaseMissing('telegram_accounts', ['telegram_user_id' => '777888999']);
    }

    public function test_telegram_linking_rejects_identity_owned_by_another_user(): void
    {
        $owner = User::factory()->create();
        TelegramAccount::create([
            'user_id' => $owner->id,
            'telegram_user_id' => '777888999',
            'linked_at' => now(),
        ]);

        $attacker = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/auth/telegram/link', ['telegram' => $this->telegramPayload(['id' => '777888999'])])
            ->assertStatus(409);

        $this->assertSame(
            $owner->id,
            TelegramAccount::where('telegram_user_id', '777888999')->value('user_id'),
            'Identity must never be transferred'
        );
    }

    public function test_telegram_unlink_allowed_when_password_login_exists(): void
    {
        $user = User::factory()->create(); // has a password -> another method exists
        TelegramAccount::create([
            'user_id' => $user->id,
            'telegram_user_id' => '777888999',
            'linked_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/v1/auth/telegram')
            ->assertOk();

        $this->assertDatabaseMissing('telegram_accounts', ['user_id' => $user->id]);
    }
}
