<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifies Google ID tokens server-side.
 *
 * SECURITY: This service exists because /auth/google/mobile used to trust
 * client-supplied google_id/email fields, which allowed anyone to sign in
 * as any known email address (authentication bypass). Identity claims are
 * now read exclusively from a token Google has signed and this server has
 * verified: signature (RS256 via Google's JWKS), issuer, audience
 * (services.google.client_id), and issued/expiry claims.
 */
class GoogleTokenVerifier
{
    /** Clock leeway (seconds) for exp/iat checks. */
    private const CLOCK_SKEW = 60;

    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const JWKS_CACHE_KEY = 'auth.google.jwks';

    /**
     * Verify an ID token and return its identity claims.
     *
     * @return array{ok: bool, reason: ?string, claims: ?array{sub: string, email: string, email_verified: bool, name: string, picture: string}}
     */
    public static function verify(?string $idToken): array
    {
        if (! is_string($idToken) || $idToken === '') {
            return ['ok' => false, 'reason' => 'missing_token', 'claims' => null];
        }

        $parts = explode('.', $idToken);

        // A Google ID token is a compact JWS: header.payload.signature.
        if (count($parts) !== 3 || in_array('', $parts, true)) {
            return ['ok' => false, 'reason' => 'malformed_token', 'claims' => null];
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = json_decode(self::b64urlDecode($headerB64), true);
        $payload = json_decode(self::b64urlDecode($payloadB64), true);

        if (! is_array($header) || ! is_array($payload)) {
            return ['ok' => false, 'reason' => 'undecodable_token', 'claims' => null];
        }

        // Only Google-signed RS256 tokens with a key id are accepted. This
        // also rejects "alg: none" and symmetric-algorithm confusion tricks.
        $alg = $header['alg'] ?? '';
        $kid = $header['kid'] ?? '';
        if ($alg !== 'RS256' || ! is_string($kid) || $kid === '') {
            return ['ok' => false, 'reason' => 'unsupported_alg', 'claims' => null];
        }

        $jwks = self::googleJwks();
        if ($jwks === null) {
            Log::error('google_token_verify.jwks_unavailable');

            return ['ok' => false, 'reason' => 'jwks_unavailable', 'claims' => null];
        }

        $jwk = collect($jwks['keys'] ?? [])->first(fn ($k) => ($k['kid'] ?? null) === $kid);

        // Unknown kid usually means Google rotated keys while our cache is
        // still fresh — force one cache-busting refresh before giving up.
        if (! $jwk) {
            $jwks = self::googleJwks(true);
            $jwk = collect($jwks['keys'] ?? [])->first(fn ($k) => ($k['kid'] ?? null) === $kid);

            if (! $jwk) {
                return ['ok' => false, 'reason' => 'unknown_key', 'claims' => null];
            }
        }

        $pem = self::jwkToPem($jwk);
        if ($pem === null) {
            return ['ok' => false, 'reason' => 'key_error', 'claims' => null];
        }

        $signatureOk = openssl_verify(
            $headerB64.'.'.$payloadB64,
            self::b64urlDecode($signatureB64),
            $pem,
            OPENSSL_ALGO_SHA256
        );

        if ($signatureOk !== 1) {
            return ['ok' => false, 'reason' => 'bad_signature', 'claims' => null];
        }

        // ---- Registered claims -------------------------------------------------
        $now = time();
        $leeway = self::CLOCK_SKEW;

        $exp = $payload['exp'] ?? null;
        if (! is_numeric($exp) || $now > ((int) $exp + $leeway)) {
            return ['ok' => false, 'reason' => 'expired', 'claims' => null];
        }

        $iat = $payload['iat'] ?? null;
        if (! is_numeric($iat) || (int) $iat > ($now + $leeway)) {
            return ['ok' => false, 'reason' => 'issued_in_future', 'claims' => null];
        }

        $iss = $payload['iss'] ?? '';
        if (! in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            return ['ok' => false, 'reason' => 'bad_issuer', 'claims' => null];
        }

        // The token must have been issued for THIS app's OAuth client.
        $clientId = (string) config('services.google.client_id');
        if ($clientId === '' || ($payload['aud'] ?? '') !== $clientId) {
            return ['ok' => false, 'reason' => 'bad_audience', 'claims' => null];
        }

        if (empty($payload['sub']) || empty($payload['email'])) {
            return ['ok' => false, 'reason' => 'missing_claims', 'claims' => null];
        }

        return [
            'ok' => true,
            'reason' => null,
            'claims' => [
                'sub' => (string) $payload['sub'],
                'email' => (string) $payload['email'],
                'email_verified' => (bool) ($payload['email_verified'] ?? false),
                'name' => (string) ($payload['name'] ?? ''),
                'picture' => (string) ($payload['picture'] ?? ''),
            ],
        ];
    }

    /**
     * Fetch Google's public signing keys, cached (1 hour) to avoid a
     * network round trip on every login.
     */
    private static function googleJwks(bool $forceRefresh = false): ?array
    {
        try {
            if (! $forceRefresh) {
                $cached = Cache::get(self::JWKS_CACHE_KEY);
                if (is_array($cached)) {
                    return $cached;
                }
            }

            $response = Http::timeout(5)->retry(2, 200)->get(self::JWKS_URL);

            if (! $response->successful()) {
                Log::warning('google_token_verify.jwks_http_error', ['status' => $response->status()]);

                return $forceRefresh ? null : Cache::get(self::JWKS_CACHE_KEY);
            }

            $jwks = $response->json();

            if (! is_array($jwks) || empty($jwks['keys'])) {
                return null;
            }

            Cache::put(self::JWKS_CACHE_KEY, $jwks, now()->addHour());

            return $jwks;
        } catch (\Throwable $e) {
            Log::error('google_token_verify.jwks_fetch_failed', ['error' => $e->getMessage()]);

            return $forceRefresh ? null : Cache::get(self::JWKS_CACHE_KEY);
        }
    }

    /** URL-safe base64 decode with padding repair. */
    private static function b64urlDecode(string $data): string|false
    {
        $b64 = strtr($data, '-_', '+/');
        $pad = strlen($b64) % 4;

        if ($pad) {
            $b64 .= str_repeat('=', 4 - $pad);
        }

        return base64_decode($b64);
    }

    /**
     * Convert a RSA JWK to the PEM public key openssl_verify expects.
     * Implemented directly so no new composer dependency is needed.
     */
    private static function jwkToPem(array $jwk): ?string
    {
        if (($jwk['kty'] ?? '') !== 'RSA') {
            return null;
        }

        $n = self::b64urlDecode((string) ($jwk['n'] ?? ''));
        $e = self::b64urlDecode((string) ($jwk['e'] ?? ''));

        if ($n === false || $e === false || $n === '' || $e === '') {
            return null;
        }

        // SubjectPublicKeyInfo = SEQUENCE { AlgorithmIdentifier(rsaEncryption), BIT STRING { RSAPublicKey } }
        $rsaPublicKey = self::derSequence(self::derInteger($n).self::derInteger($e));
        $bitString = "\x03".self::derLength(strlen($rsaPublicKey) + 1)."\x00".$rsaPublicKey;
        $algorithmIdentifier = hex2bin('300d06092a864886f70d0101010500');
        $subjectPublicKeyInfo = self::derSequence($algorithmIdentifier.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }

    private static function derInteger(string $raw): string
    {
        // DER integers are signed; prepend a zero byte when the high bit is set.
        if (ord($raw[0]) > 0x7f) {
            $raw = "\x00".$raw;
        }

        return "\x02".self::derLength(strlen($raw)).$raw;
    }

    private static function derSequence(string $content): string
    {
        return "\x30".self::derLength(strlen($content)).$content;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
