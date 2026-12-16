<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every API error as {"message","code","errors"?} (PRD 14.1).
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $exception instanceof ApiException => $this->respond($exception->getMessage(), $exception->errorCode(), $exception->status()),
            $exception instanceof ValidationException => $this->respond(
                'Data yang dikirim tidak valid.',
                'VALIDATION_FAILED',
                422,
                $exception->errors(),
            ),
            $exception instanceof AuthenticationException => $this->respond('Belum terautentikasi.', 'UNAUTHENTICATED', 401),
            $exception instanceof AuthorizationException,
            $exception instanceof AccessDeniedHttpException => $this->respond('Anda tidak memiliki akses untuk tindakan ini.', 'FORBIDDEN', 403),
            $exception instanceof ModelNotFoundException,
            $exception instanceof NotFoundHttpException => $this->respond('Data tidak ditemukan.', 'NOT_FOUND', 404),
            $exception instanceof ThrottleRequestsException => $this->respond(
                'Terlalu banyak permintaan. Coba lagi nanti.',
                'RATE_LIMITED',
                429,
                headers: $exception->getHeaders(),
            ),
            $exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500 => $this->respond(
                $exception->getMessage() !== '' ? $exception->getMessage() : 'Permintaan tidak dapat diproses.',
                'HTTP_'.$exception->getStatusCode(),
                $exception->getStatusCode(),
            ),
            default => $this->respond('Terjadi kesalahan pada server.', 'SERVER_ERROR', 500),
        };
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>  $headers
     */
    private function respond(string $message, string $code, int $status, ?array $errors = null, array $headers = []): JsonResponse
    {
        $body = ['message' => $message, 'code' => $code];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers);
    }
}
