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

        return new JsonResponse($report, $report['status'] === 'ok' ? 200 : 503);
    }
}
