<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * Base class for domain errors that map to a fixed API error code (PRD 14.1).
 */
abstract class ApiException extends RuntimeException
{
    abstract public function errorCode(): string;

    abstract public function status(): int;
}
