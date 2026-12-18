<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\HealthCheck;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(HealthCheck $healthCheck): JsonResponse
    {
        $report = $healthCheck->report();

        if ($report['status'] !== 'ok') {
            /**
             * @status 503
             *
             * @body array{status: 'degraded', db: 'down', queue: array{pending: null}}
             */
            return new JsonResponse($report, 503);
        }

        /** @body array{status: 'ok', db: 'ok', queue: array{pending: int}} */
        return new JsonResponse($report);
    }
}
