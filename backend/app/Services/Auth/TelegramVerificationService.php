<?php

namespace App\Services\Auth;

/**
 * Verifies Telegram Login Widget authentication payloads using Telegram's
 * official verification algorithm:
 *
 *   secret_key = SHA256(bot_token)
 *   expected   = hex(MD5_HMAC(secret_key, data_check_string))
 *
 * where data_check_string is every received field (except `hash`) joined as
 * "\n"-separated `key=value` lines in ascending alphabetical key order.
 *
 * SECURITY: Nothing about the payload is trusted until this check passes —
 * not telegram_user_id, not username, not auth_date. Comparison is
 * timing-safe (hash_equals). Stale payloads (auth_date older than the
 * configured freshness window) are rejected to block replay of old
 * intercepts.
 */
class TelegramVerificationService
{
    /** Default: an auth payload is valid for 24 hours after auth_date. */
    public const DEFAULT_MAX_AGE_SECONDS = 86400;

    /**
     * @param  array<string, mixed>|null  $payload  Raw widget callback fields.
     * @param  string|null  $botToken  Override for unit tests; defaults to config.
     * @param  int|null  $maxAge  Override for unit tests; defaults to config.
     * @return array{ok: bool, reason: ?string, identity: ?array{id: string, username: ?string, first_name: ?string, last_name: ?string, photo_url: ?string, auth_date: int}}
     */
    public function verify(?array $payload, ?string $botToken = null, ?int $maxAge = null): array
    {
        if (! is_array($payload) || $payload === []) {
            return ['ok' => false, 'reason' => 'missing_payload', 'identity' => null];
        }

        $botToken = $botToken ?? (string) config('services.telegram.bot_token');
        if ($botToken === '') {
            report(new \RuntimeException('telegram_verify.bot_token_missing'));

            return ['ok' => false, 'reason' => 'not_configured', 'identity' => null];
        }

        $hash = $payload['hash'] ?? null;
        if (! is_string($hash) || $hash === '') {
            return ['ok' => false, 'reason' => 'missing_hash', 'identity' => null];
        }

        $authDate = $payload['auth_date'] ?? null;
        if (! is_numeric($authDate)) {
            return ['ok' => false, 'reason' => 'missing_auth_date', 'identity' => null];
        }
        $authDate = (int) $authDate;

        // Telegram user ids are positive integers, up to ~10^20. Forms send
        // strings, JSON sends ints (or floats once beyond 2^53). Anything
        // else — negative, fractional like '12.5', scientific notation —
        // is not a Telegram id and must be rejected outright.
        $rawId = $payload['id'] ?? null;
        $id = null;
        if (is_int($rawId) && $rawId > 0) {
            $id = (string) $rawId;
        } elseif (is_string($rawId) && preg_match('/^\d{1,20}$/', $rawId)) {
            $id = $rawId;
        } elseif (is_float($rawId) && $rawId > 0 && floor($rawId) === $rawId && $rawId < 1e20) {
            $id = sprintf('%.0f', $rawId);
        } else {
            return ['ok' => false, 'reason' => 'invalid_telegram_id', 'identity' => null];
        }

        // ---- Freshness (replay window) ------------------------------------
        $maxAge = $maxAge ?? (int) config(
            'services.telegram.auth_max_age_seconds',
            self::DEFAULT_MAX_AGE_SECONDS
        );
        if ($maxAge > 0 && (time() - $authDate) > $maxAge) {
            return ['ok' => false, 'reason' => 'expired_auth_date', 'identity' => null];
        }
        if ($authDate > (time() + 60)) {
            return ['ok' => false, 'reason' => 'future_auth_date', 'identity' => null];
        }

        // ---- data_check_string ---------------------------------------------
        $dataCheckString = $this->buildDataCheckString($payload);

        // ---- HMAC-SHA256(key=SHA256(bot_token), data) -----------------------
        $secretKey = hash('sha256', $botToken, true);
        $expected = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (! hash_equals($expected, strtolower($hash))) {
            return ['ok' => false, 'reason' => 'bad_signature', 'identity' => null];
        }

        $identity = [
            'id' => $id,
            'username' => isset($payload['username']) && is_scalar($payload['username'])
                ? (string) $payload['username'] : null,
            'first_name' => isset($payload['first_name']) && is_scalar($payload['first_name'])
                ? (string) $payload['first_name'] : null,
            'last_name' => isset($payload['last_name']) && is_scalar($payload['last_name'])
                ? (string) $payload['last_name'] : null,
            'photo_url' => isset($payload['photo_url']) && is_scalar($payload['photo_url'])
                ? (string) $payload['photo_url'] : null,
            'auth_date' => $authDate,
        ];

        return ['ok' => true, 'reason' => null, 'identity' => $identity];
    }

    /**
     * Build the canonical data_check_string: every field except `hash`,
     * as `key=value`, sorted by key (byte order), joined with "\n".
     */
    private function buildDataCheckString(array $payload): string
    {
        $check = [];
        foreach ($payload as $key => $value) {
            if ($key === 'hash') {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                // The widget never sends nested values; anything nested is a
                // forged payload and must fail the signature check anyway.
                $value = json_encode($value);
            }
            $check[$key] = $key.'='.((string) $value);
        }

        ksort($check, SORT_STRING);

        return implode("\n", $check);
    }
}
