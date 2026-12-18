<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

/**
 * POST /admin/demo/reset while ALLOW_DEMO_RESET is not true.
 */
final class DemoResetDisabledException extends ApiException
{
    public static function create(): self
    {
        return new self('Reset demo dinonaktifkan. Set ALLOW_DEMO_RESET=true untuk mengizinkannya.');
    }

    public function errorCode(): string
    {
        return 'FORBIDDEN';
    }

    public function status(): int
    {
        return 403;
    }
}
