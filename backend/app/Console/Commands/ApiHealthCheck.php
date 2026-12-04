<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Probe the previously-failing public API endpoints and report status codes
 * + response bodies so a deployment can be re-verified against production
 * after the fixes are shipped.
 *
 *   php artisan api:health-check --base-url=https://ofijan.barakaagroplc.com
 *   php artisan api:health-check --base-url=... --token=<sanctum-token> --quiz-id=10019
 *
 * Non-destructive by design: the GET checks are read-only, and the resume /
 * submit-proof POSTs send deliberately invalid payloads so they are rejected
 * by validation (422) instead of creating real data.
 */
class ApiHealthCheck extends Command
{
    protected $signature = 'api:health-check
        {--base-url= : API base URL (default: config("app.url"))}
        {--token= : Optional Sanctum bearer token for authenticated endpoints}
        {--quiz-id=1 : Quiz id to probe for the quiz-engine resume endpoint}
        {--timeout=15 : HTTP timeout in seconds}';

    protected $description = 'Health-check the previously-failing API endpoints (daily-quizzes, exams/public, quiz resume, submit-proof)';

    public function handle(): int
    {
        $baseUrl = rtrim($this->option('base-url') ?: config('app.url'), '/');
        $token = $this->option('token');
        $quizId = (int) $this->option('quiz-id');
        $timeout = (int) $this->option('timeout');

        $this->info("Health-checking {$baseUrl}" . ($token ? ' (authenticated)' : ' (unauthenticated)'));

        $checks = [
            'GET  /api/v1/exams/daily-quizzes' => [
                'method'   => 'GET',
                'url'      => '/api/v1/exams/daily-quizzes',
                'expected' => [200],
            ],
            'GET  /api/v1/exams/public' => [
                'method'   => 'GET',
                'url'      => '/api/v1/exams/public',
                'expected' => [200],
            ],
            'GET  /api/v1/exams/public?category=quiz' => [
                'method'   => 'GET',
                'url'      => '/api/v1/exams/public?category=quiz',
                'expected' => [200],
            ],
            "POST /api/v1/quiz-engine/quizzes/{$quizId}/resume" => [
                'method'   => 'POST',
                'url'      => "/api/v1/quiz-engine/quizzes/{$quizId}/resume",
                // Without a token the route is behind auth:sanctum, so 401
                // already proves the route exists. With a token: 404
                // (ATTEMPT_NOT_FOUND for a valid quiz with no attempt — or a
                // missing quiz row = data gap), 200 (attempt loaded),
                // 403 (ownership/expiry), 409/422 (state conflicts). A 401
                // with a token supplied means the token itself is invalid.
                'expected' => $token ? [200, 403, 404, 409, 422] : [401],
                // A 404 is only acceptable when the body carries the structured
                // ATTEMPT_NOT_FOUND marker; a bare 404 means the route itself
                // is missing (stale route cache / not deployed) and must fail.
                'body_markers' => ['404' => 'ATTEMPT_NOT_FOUND'],
            ],
            'POST /api/v1/payments/submit-proof (invalid payload -> 422)' => [
                'method'   => 'POST',
                'url'      => '/api/v1/payments/submit-proof',
                // Deliberately invalid: no screenshot file and a bogus plan id,
                // so the request fails validation (422) and no real payment row
                // is created. Without a token the route returns 401; a 401 with
                // a token supplied means the token is invalid.
                'expected' => $token ? [422] : [401],
                'payload'  => [
                    'plan_id'         => 99999999,
                    'amount'          => 0,
                    'payment_method'    => 'Telebirr',
                    'transaction_id'    => 'HEALTH-CHECK-' . now()->timestamp,
                    'payment_account_id' => 1,
                ],
            ],
        ];

        $failures = 0;

        foreach ($checks as $label => $check) {
            try {
                $response = $this->send($baseUrl, $check, $token, $timeout);
                $status = $response->status();
                $ok = in_array($status, $check['expected'], true);
                $markerFailed = false;

                // Statuses that must carry a specific body marker (e.g. the
                // resume 404 must be the structured ATTEMPT_NOT_FOUND, not a
                // bare route-missing 404) are enforced here so a stale route
                // cache cannot green-light the check.
                if ($ok && isset($check['body_markers'][$status])) {
                    $marker = $check['body_markers'][$status];
                    if (!str_contains($response->body(), $marker)) {
                        $ok = false;
                        $markerFailed = true;
                        $this->warn("      → HTTP {$status} body must contain \"{$marker}\" — a bare {$status} means the route is missing or the resource does not exist (run `php artisan route:clear` if the route is in code).");
                    }
                }

                $this->line(sprintf('  %s HTTP %-3d %s', $ok ? '✅' : '❌', $status, $label));

                $body = $this->summarizeBody($response->body());
                $this->line('      ' . ($body !== '' ? $body : '(empty body)'));

                if (! $ok) {
                    $failures++;
                    // The marker-failure warning already explains this 404;
                    // skip the generic hint so the output is not contradictory.
                    if (! $markerFailed) {
                        $this->hint($status);
                    }
                }
            } catch (ConnectionException $e) {
                $this->error("  ❌ CONNECTION ERROR — {$label}: {$e->getMessage()}");
                $failures++;
            } catch (\Throwable $e) {
                $this->error("  ❌ ERROR — {$label}: {$e->getMessage()}");
                $failures++;
            }
        }

        $this->newLine();

        if ($failures === 0) {
            $this->info('✅ All endpoints responded as expected.');

            return Command::SUCCESS;
        }

        $this->error("❌ {$failures} endpoint(s) failed. See the hints above / storage/logs/laravel.log.");

        return Command::FAILURE;
    }

    /**
     * Execute a single check request (optionally authenticated).
     */
    private function send(string $baseUrl, array $check, ?string $token, int $timeout)
    {
        $request = Http::baseUrl($baseUrl)->timeout($timeout)
            ->withHeaders(['Accept' => 'application/json']);

        if ($token) {
            $request->withToken($token);
        }

        if ($check['method'] === 'GET') {
            return $request->get($check['url']);
        }

        return $request->post($check['url'], $check['payload'] ?? []);
    }

    /**
     * Pretty-print the response body, truncated for console readability.
     */
    private function summarizeBody(string $body): string
    {
        if ($body === '') {
            return '';
        }

        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $body = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return strlen($body) > 500 ? substr($body, 0, 497) . '…' : $body;
    }

    /**
     * Map an unexpected status to an actionable deployment hint.
     */
    private function hint(int $status): void
    {
        $hints = [
            404 => '→ Route/resource not found. If the route exists in code, run `php artisan route:clear` (stale route cache). For resume, a 404 with message ATTEMPT_NOT_FOUND means the quiz exists but the student has no attempt; a bare 404 means the quiz exam id is missing (data gap).',
            500 => '→ Server error. Check storage/logs/laravel.log. Likely a missing table (run `php artisan migrate --force`) or a code bug.',
            401 => '→ Unauthenticated. Without --token this is the expected proof that the route exists; if --token WAS passed, the token is missing/expired/invalid.',
            403 => '→ Forbidden. Confirm the token belongs to an active user (and a premium one for quiz access).',
        ];

        $this->warn('      ' . ($hints[$status] ?? "→ Unexpected status {$status}."));
    }
}
