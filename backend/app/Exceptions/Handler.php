<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        AuthenticationException::class,
        ValidationException::class,
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Convert an authentication exception into a JSON response.
     */
    protected function unauthenticated($request, AuthenticationException $exception): \Illuminate\Http\JsonResponse
    {
        return $this->buildJsonResponse(401, 'Unauthenticated', 'Please login to access this resource');
    }

    /**
     * Convert a validation exception into a JSON response.
     */
    protected function invalidJson($request, ValidationException $exception): \Illuminate\Http\JsonResponse
    {
        return $this->buildJsonResponse(422, 'Validation failed', 'The given data was invalid', $exception->errors());
    }

    /**
     * Convert an authorization exception into a JSON response.
     */
    protected function handleAuthorizationException($request, AuthorizationException $exception): \Illuminate\Http\JsonResponse
    {
        return $this->buildJsonResponse(403, 'Unauthorized', 'You do not have permission to perform this action');
    }

    /**
     * Render an exception into an HTTP response.
     */
    public function render($request, Throwable $exception)
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return $this->handleApiException($request, $exception);
        }

        return parent::render($request, $exception);
    }

    /**
     * Handle API exceptions with consistent JSON responses.
     */
    protected function handleApiException($request, Throwable $exception)
    {
        // Determine API version from request
        $version = 'v1';
        if (preg_match('#/api/v(\d+)/#', $request->path(), $matches)) {
            $version = 'v' . $matches[1];
        }

        if ($exception instanceof ValidationException) {
            return $this->buildJsonResponse(422, 'Validation failed', 'The given data was invalid', $exception->errors(), $version);
        }

        if ($exception instanceof ModelNotFoundException) {
            $model = class_basename($exception->getModel());
            return $this->buildJsonResponse(404, 'Not found', "{$model} not found", version: $version);
        }

        if ($exception instanceof NotFoundHttpException) {
            return $this->buildJsonResponse(404, 'Not found', 'Endpoint not found', version: $version);
        }

        if ($exception instanceof MethodNotAllowedHttpException) {
            return $this->buildJsonResponse(405, 'Method not allowed', 'HTTP method not allowed for this endpoint', version: $version);
        }

        if ($exception instanceof AuthenticationException) {
            return $this->buildJsonResponse(401, 'Unauthenticated', $exception->getMessage(), version: $version);
        }

        if ($exception instanceof AuthorizationException) {
            return $this->buildJsonResponse(403, 'Unauthorized', $exception->getMessage(), version: $version);
        }

        if ($exception instanceof HttpException) {
            return $this->buildJsonResponse($exception->getStatusCode(), 'Request denied', $exception->getMessage() ?: 'Request denied', version: $version);
        }

        if ($exception instanceof TooManyRequestsHttpException) {
            return $this->buildJsonResponse(429, 'Too many requests', 'Please try again later', version: $version);
        }

        if ($exception instanceof QueryException) {
            \Log::error('Database Query Error: ' . $exception->getMessage());
            return $this->buildJsonResponse(500, 'Database error', 'A database error occurred', version: $version);
        }

        // Default 500 error
        $logMessage = sprintf('[%s] %s in %s:%d', get_class($exception), $exception->getMessage(), $exception->getFile(), $exception->getLine());
        \Log::error($logMessage);

        return $this->buildJsonResponse(500, 'Server error', 'An unexpected error occurred', version: $version);
    }

    /**
     * Build a consistent JSON response envelope.
     */
    protected function buildJsonResponse(
        int $statusCode,
        string $error,
        string $message,
        ?array $errors = null,
        string $version = 'v1'
    ): \Illuminate\Http\JsonResponse {
        $response = [
            'success' => false,
            'message' => $message,
            'meta' => [
                'version' => $version,
            ],
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        if (config('app.debug')) {
            $response['meta']['error_type'] = $error;
        }

        // CORS headers are handled by the global HandleCors middleware and custom CORS middleware
        // No need to manually set CORS headers here to avoid duplication

        return response()->json($response, $statusCode);
    }
}
