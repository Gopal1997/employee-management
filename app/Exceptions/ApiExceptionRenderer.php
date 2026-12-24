<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns every exception thrown during an API request into the standard
 * error format: { "success": false, "message": "...", "errors": {...} }.
 *
 * Registered once in bootstrap/app.php. Returns null for non-API requests
 * so Laravel's default rendering still applies there.
 */
class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        return match (true) {
            // Already a complete response (e.g. thrown by a Form Request); let Laravel send it.
            $e instanceof HttpResponseException => null,

            $e instanceof ValidationException => $this->respond(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $e->errors(),
            ),

            $e instanceof AuthenticationException => $this->respond(
                'Unauthenticated.',
                Response::HTTP_UNAUTHORIZED,
            ),

            $e instanceof BusinessException => $this->respond($e->getMessage(), $e->status()),

            // Laravel has already converted ModelNotFound, AuthorizationException,
            // throttling etc. into HTTP exceptions at this point.
            $e instanceof HttpExceptionInterface => $this->respond(
                $this->httpMessage($e),
                $e->getStatusCode(),
                headers: $e->getHeaders(),
            ),

            default => $this->respond(
                'Server error. Please try again later.',
                Response::HTTP_INTERNAL_SERVER_ERROR,
                debug: $this->debugDetails($e),
            ),
        };
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>|null  $debug
     * @param  array<string, string>  $headers
     */
    private function respond(
        string $message,
        int $status,
        ?array $errors = null,
        ?array $debug = null,
        array $headers = [],
    ): JsonResponse {
        $body = ['success' => false, 'message' => $message];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        if ($debug !== null) {
            $body['debug'] = $debug;
        }

        return new JsonResponse($body, $status, $headers);
    }

    private function httpMessage(HttpExceptionInterface $e): string
    {
        return match ($e->getStatusCode()) {
            // Never echo the default 404 message: it contains the model class name.
            Response::HTTP_NOT_FOUND => 'Resource not found.',
            Response::HTTP_METHOD_NOT_ALLOWED => 'Method not allowed.',
            Response::HTTP_TOO_MANY_REQUESTS => 'Too many requests. Please try again later.',
            Response::HTTP_FORBIDDEN => $e->getMessage() ?: 'This action is unauthorized.',
            default => $e->getMessage() ?: (Response::$statusTexts[$e->getStatusCode()] ?? 'Error.'),
        };
    }

    /**
     * Details for developers, only when APP_DEBUG is on. Never a stack trace.
     *
     * @return array<string, string>|null
     */
    private function debugDetails(Throwable $e): ?array
    {
        if (! config('app.debug')) {
            return null;
        }

        return [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'location' => $e->getFile().':'.$e->getLine(),
        ];
    }
}
