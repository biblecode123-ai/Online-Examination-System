<?php

namespace Tests\Unit\Services\Auth;

use App\Services\Auth\TelegramVerificationService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the Telegram Login Widget payload verifier.
 *
 * Pure logic — signs payloads with a known test bot token so every branch
 * of TelegramVerificationService::verify() is exercised without a database
 * or network.
 */
class TelegramVerificationServiceTest extends TestCase
{
    private const BOT_TOKEN = '123456:TEST-abcDEFghiJKLmnoPQRstuVWXyz';

    private TelegramVerificationService $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new TelegramVerificationService;
    }

    /** Sign a payload exactly the way Telegram's widget does. */
    private function sign(array $payload): string
    {
        $checks = [];
        foreach ($payload as $key => $value) {
            if ($key === 'hash') {
                continue;
            }
            $checks[$key] = $key.'='.(is_array($value) ? json_encode($value) : (string) $value);
        }
        ksort($checks, SORT_STRING);

        $secret = hash('sha256', self::BOT_TOKEN, true);

        return hash_hmac('sha256', implode("\n", $checks), $secret);
    }

    private function validPayload(array $overrides = []): array
    {
        $payload = array_merge([
            'id' => '987654321',
            'first_name' => 'Abebe',
            'last_name' => 'Bikila',
            'username' => 'abebe_t',
            'photo_url' => 'https://t.me/i/abebe.jpg',
            'auth_date' => (string) time(),
        ], $overrides);

        $payload['hash'] = $this->sign($payload);

        return $payload;
    }

    public function test_valid_payload_is_accepted(): void
    {
        $result = $this->verifier->verify($this->validPayload(), self::BOT_TOKEN, 86400);

        $this->assertTrue($result['ok'], 'reason: '.($result['reason'] ?? ''));
        $this->assertSame('987654321', $result['identity']['id']);
        $this->assertSame('abebe_t', $result['identity']['username']);
        $this->assertSame('Abebe', $result['identity']['first_name']);
    }

    public function test_field_order_does_not_matter(): void
    {
        // Same fields, insertion order scrambled — canonical sorting must
        // still produce the same data_check_string.
        $payload = [
            'auth_date' => (string) time(),
            'photo_url' => 'https://t.me/i/abebe.jpg',
            'username' => 'abebe_t',
            'last_name' => 'Bikila',
            'first_name' => 'Abebe',
            'id' => '987654321',
        ];
        $payload['hash'] = $this->sign($payload);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertTrue($result['ok'], 'reason: '.($result['reason'] ?? ''));
    }

    public function test_tampered_field_is_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['username'] = 'victim_admin'; // field flipped AFTER signing

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('bad_signature', $result['reason']);
    }

    public function test_wrong_hash_is_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['hash'] = str_repeat('0', 64);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('bad_signature', $result['reason']);
    }

    public function test_hash_signed_with_different_bot_token_is_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['hash'] = hash_hmac(
            'sha256',
            'id=1&auth_date='.time(),
            hash('sha256', '111111:ATTACKER-TOKEN', true)
        );

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('bad_signature', $result['reason']);
    }

    public function test_missing_hash_is_rejected(): void
    {
        $payload = $this->validPayload();
        unset($payload['hash']);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_hash', $result['reason']);
    }

    public function test_missing_auth_date_is_rejected(): void
    {
        $payload = $this->validPayload();
        unset($payload['auth_date']);
        $payload['hash'] = $this->sign($payload); // re-signed, still no auth_date

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_auth_date', $result['reason']);
    }

    public function test_expired_payload_is_rejected(): void
    {
        $payload = $this->validPayload(['auth_date' => (string) (time() - 86401)]);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('expired_auth_date', $result['reason']);
    }

    public function test_payload_within_freshness_window_is_accepted(): void
    {
        $payload = $this->validPayload(['auth_date' => (string) (time() - 3600)]);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertTrue($result['ok'], 'reason: '.($result['reason'] ?? ''));
    }

    public function test_future_auth_date_is_rejected(): void
    {
        $payload = $this->validPayload(['auth_date' => (string) (time() + 3600)]);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('future_auth_date', $result['reason']);
    }

    public function test_invalid_telegram_ids_are_rejected(): void
    {
        foreach (['-5', 'abc', '12.5', '', null, '9'.str_repeat('9', 25)] as $badId) {
            $payload = $this->validPayload(['id' => $badId]);
            if ($badId !== null) {
                $payload['hash'] = $this->sign($payload);
            }

            $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

            $this->assertFalse($result['ok'], "id '".var_export($badId, true)."' should be rejected");
            $this->assertSame('invalid_telegram_id', $result['reason']);
        }
    }

    public function test_missing_payload_is_rejected(): void
    {
        $this->assertFalse($this->verifier->verify(null, self::BOT_TOKEN, 86400)['ok']);
        $this->assertFalse($this->verifier->verify([], self::BOT_TOKEN, 86400)['ok']);
    }

    public function test_oversized_hash_is_rejected_safely(): void
    {
        // hash_equals throws on different-length binary args in old PHP; the
        // service must reject without error for any hash shape.
        $payload = $this->validPayload();
        $payload['hash'] = 'short';

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertFalse($result['ok']);
        $this->assertSame('bad_signature', $result['reason']);
    }

    public function test_numeric_id_types_normalize_to_string(): void
    {
        // Widgets POST auth_date/id as strings in forms but as numbers via
        // JSON; both must verify and normalize to string identity ids.
        $payload = $this->validPayload();
        $payload['id'] = 987654321; // int instead of string
        $payload['hash'] = $this->sign($payload);

        $result = $this->verifier->verify($payload, self::BOT_TOKEN, 86400);

        $this->assertTrue($result['ok'], 'reason: '.($result['reason'] ?? ''));
        $this->assertSame('987654321', $result['identity']['id']);
        $this->assertIsString($result['identity']['id']);
    }
}
