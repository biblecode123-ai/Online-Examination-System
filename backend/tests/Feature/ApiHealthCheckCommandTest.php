<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Validates the api:health-check artisan command against faked responses.
 */
class ApiHealthCheckCommandTest extends TestCase
{
    /** @test */
    public function it_exits_zero_when_all_endpoints_respond_expectedly()
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/v1/exams/daily-quizzes')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/exams/public')) {
                return Http::response(['data' => []], 200);
            }
            // No --token: the authed routes return 401, which proves they exist.
            if (str_contains($url, '/api/v1/quiz-engine/quizzes/')) {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }
            if (str_contains($url, '/api/v1/payments/submit-proof')) {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }

            return Http::response(['message' => 'unexpected route'], 404);
        });

        $exitCode = Artisan::call('api:health-check', ['--base-url' => 'https://example.test']);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('All endpoints responded as expected.', $output);
        $this->assertStringContainsString('HTTP 401', $output);
    }

    /** @test */
    public function it_accepts_structured_resume_404_when_token_is_provided()
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/v1/exams/daily-quizzes')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/exams/public')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/quiz-engine/quizzes/')) {
                // Valid quiz, no attempt yet -> structured ATTEMPT_NOT_FOUND.
                return Http::response(['success' => false, 'message' => 'ATTEMPT_NOT_FOUND'], 404);
            }
            if (str_contains($url, '/api/v1/payments/submit-proof')) {
                // Invalid payload -> validation 422, no row created.
                return Http::response(['errors' => ['screenshot' => ['The screenshot field is required.']]], 422);
            }

            return Http::response(['message' => 'unexpected route'], 404);
        });

        $exitCode = Artisan::call('api:health-check', [
            '--base-url' => 'https://example.test',
            '--token'    => 'valid-token',
            '--quiz-id'  => 10019,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        // With a token, a 401 would be a failure — so the structured 404 body
        // must be surfaced so the operator can tell data-gap from auth failure.
        $this->assertStringContainsString('ATTEMPT_NOT_FOUND', $output);
    }

    /** @test */
    public function it_fails_on_bare_resume_404_without_the_attempt_marker()
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/v1/exams/daily-quizzes')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/exams/public')) {
                return Http::response(['data' => []], 200);
            }
            // BARE 404 — no ATTEMPT_NOT_FOUND marker: the resume route itself
            // is missing (stale route cache / not deployed). Must FAIL even
            // though 404 is in the token-aware expected list.
            if (str_contains($url, '/api/v1/quiz-engine/quizzes/')) {
                return Http::response(['message' => 'Not Found'], 404);
            }
            if (str_contains($url, '/api/v1/payments/submit-proof')) {
                return Http::response(['errors' => ['screenshot' => ['The screenshot field is required.']]], 422);
            }

            return Http::response(['message' => 'unexpected route'], 404);
        });

        $exitCode = Artisan::call('api:health-check', [
            '--base-url' => 'https://example.test',
            '--token'    => 'valid-token',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('1 endpoint(s) failed', $output);
        $this->assertStringContainsString('bare 404 means the route is missing', $output);
    }

    /** @test */
    public function it_fails_when_token_is_provided_but_endpoint_returns_401()
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/v1/exams/daily-quizzes')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/exams/public')) {
                return Http::response(['data' => []], 200);
            }
            // Token supplied but the API still says 401 -> token invalid -> FAIL.
            if (str_contains($url, '/api/v1/quiz-engine/quizzes/')) {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }
            if (str_contains($url, '/api/v1/payments/submit-proof')) {
                return Http::response(['errors' => ['screenshot' => ['The screenshot field is required.']]], 422);
            }

            return Http::response(['message' => 'unexpected route'], 404);
        });

        $exitCode = Artisan::call('api:health-check', [
            '--base-url' => 'https://example.test',
            '--token'    => 'stale-token',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('1 endpoint(s) failed', $output);
        $this->assertStringContainsString('token is missing/expired/invalid', $output);
    }

    /** @test */
    public function it_exits_nonzero_and_prints_hint_when_an_endpoint_still_500s()
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/v1/exams/daily-quizzes')) {
                return Http::response(['data' => []], 200);
            }
            if (str_contains($url, '/api/v1/exams/public')) {
                // Regression: this endpoint used to 500 on withCount('questionsLegacy').
                // Both the plain and ?category=quiz variants hit the same handler.
                return Http::response(['message' => 'Server Error'], 500);
            }
            if (str_contains($url, '/api/v1/quiz-engine/quizzes/')) {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }
            if (str_contains($url, '/api/v1/payments/submit-proof')) {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }

            return Http::response(['message' => 'unexpected route'], 404);
        });

        $exitCode = Artisan::call('api:health-check', ['--base-url' => 'https://example.test']);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        // /exams/public AND /exams/public?category=quiz both 500 -> 2 failures.
        $this->assertStringContainsString('2 endpoint(s) failed', $output);
        $this->assertStringContainsString('storage/logs/laravel.log', $output);
        $this->assertStringContainsString('HTTP 500', $output);
    }

    /** @test */
    public function it_reports_connection_errors_as_failures()
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection refused');
        });

        $exitCode = Artisan::call('api:health-check', ['--base-url' => 'https://unreachable.test', '--timeout' => 1]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('CONNECTION ERROR', Artisan::output());
    }
}
