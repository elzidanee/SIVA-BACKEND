<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class RunAlreadyActiveException extends ApiException
{
    public function errorCode(): string
    {
        return 'RUN_ALREADY_ACTIVE';
    }

    public function status(): int
    {
        return 409;
    }
}
