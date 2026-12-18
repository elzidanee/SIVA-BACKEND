<?php

declare(strict_types=1);

namespace App\Support\OpenApi;

use App\Support\Exceptions\ApiException;
use Dedoc\Scramble\Extensions\ExceptionToResponseExtension;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types as OpenApiTypes;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Documents every error the way ApiExceptionRenderer sends it: {message, code, errors?} (PRD 14.1).
 * Scramble's own error responses carry only `message`; this extension is registered after them,
 * so it takes precedence. The status and code of an ApiException come from the class itself.
 * Responses are inline, not shared components: Scramble merges inline responses that share a
 * status (e.g. the four 409s of approve) but keeps only one reference per status.
 *
 * Scramble is a dev dependency: this class is loaded only when the OpenAPI document is built.
 */
final class ApiErrorResponseExtension extends ExceptionToResponseExtension
{
    /**
     * Framework exceptions as ApiExceptionRenderer maps them.
     *
     * @var array<class-string, array{status: int, code: string, description: string}>
     */
    private const FRAMEWORK_ERRORS = [
        ValidationException::class => ['status' => 422, 'code' => 'VALIDATION_FAILED', 'description' => 'Masukan tidak valid; rincian per field ada di `errors`.'],
        AuthenticationException::class => ['status' => 401, 'code' => 'UNAUTHENTICATED', 'description' => 'Token tidak ada, salah, atau kedaluwarsa.'],
        AuthorizationException::class => ['status' => 403, 'code' => 'FORBIDDEN', 'description' => 'Peran tidak berhak melakukan tindakan ini.'],
        AccessDeniedHttpException::class => ['status' => 403, 'code' => 'FORBIDDEN', 'description' => 'Peran tidak berhak melakukan tindakan ini.'],
        ModelNotFoundException::class => ['status' => 404, 'code' => 'NOT_FOUND', 'description' => 'Data tidak ditemukan.'],
        NotFoundHttpException::class => ['status' => 404, 'code' => 'NOT_FOUND', 'description' => 'Data tidak ditemukan.'],
        ThrottleRequestsException::class => ['status' => 429, 'code' => 'RATE_LIMITED', 'description' => 'Terlalu banyak permintaan; lihat header `Retry-After`.'],
    ];

    /**
     * What each domain error code means, for the response description.
     *
     * @var array<string, string>
     */
    private const DOMAIN_DESCRIPTIONS = [
        'PROPOSAL_NOT_OPEN' => 'Proposal sudah tidak berstatus `proposed`.',
        'STALE_PROPOSAL' => 'Klaim berubah sejak proposal dibuat; proposal ditandai `superseded`.',
        'TAMPERED' => 'Isi proposal atau persetujuan tidak cocok dengan hash atau tanda tangannya.',
        'CLAIM_LOCKED' => 'Klaim sudah diputuskan dan terkunci.',
        'RUN_ALREADY_ACTIVE' => 'Klaim sudah memiliki run agen yang aktif.',
        'INVALID_TRANSITION' => 'Status klaim tidak mengizinkan tindakan ini.',
        'EXPIRED' => 'Proposal sudah kedaluwarsa dan ditandai `expired`.',
        'FORBIDDEN' => 'Tindakan tidak diizinkan.',
    ];

    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $this->errorFor($type) !== null;
    }

    public function toResponse(Type $type): ?Response
    {
        $error = $type instanceof ObjectType ? $this->errorFor($type) : null;

        if ($error === null) {
            return null;
        }

        $body = (new OpenApiTypes\ObjectType)
            ->addProperty('message', (new OpenApiTypes\StringType)->setDescription('Pesan untuk pengguna, berbahasa Indonesia.'))
            ->addProperty('code', (new OpenApiTypes\StringType)->enum([$error['code']]));
        $required = ['message', 'code'];

        if ($error['code'] === 'VALIDATION_FAILED') {
            $body->addProperty('errors', (new OpenApiTypes\ObjectType)
                ->additionalProperties((new OpenApiTypes\ArrayType)->setItems(new OpenApiTypes\StringType))
                ->setDescription('Pesan kesalahan per field.'));
            $required[] = 'errors';
        }

        return Response::make($error['status'])
            ->setDescription("`{$error['code']}`: {$error['description']}")
            ->setContent('application/json', Schema::fromType($body->setRequired($required)));
    }

    /**
     * @return array{status: int, code: string, description: string}|null
     */
    private function errorFor(ObjectType $type): ?array
    {
        foreach (self::FRAMEWORK_ERRORS as $class => $error) {
            if ($type->isInstanceOf($class)) {
                return $error;
            }
        }

        if (! is_subclass_of($type->name, ApiException::class) || (new ReflectionClass($type->name))->isAbstract()) {
            return null;
        }

        /** @var ApiException $exception */
        $exception = (new ReflectionClass($type->name))->newInstanceWithoutConstructor();

        return [
            'status' => $exception->status(),
            'code' => $exception->errorCode(),
            'description' => self::DOMAIN_DESCRIPTIONS[$exception->errorCode()] ?? $exception->errorCode(),
        ];
    }
}
