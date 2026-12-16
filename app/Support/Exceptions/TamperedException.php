<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class TamperedException extends ApiException
{
    public function errorCode(): string
    {
        return 'TAMPERED';
    }

    public function status(): int
    {
        return 409;
    }
}
