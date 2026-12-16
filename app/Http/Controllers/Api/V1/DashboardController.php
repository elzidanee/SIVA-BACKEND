<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\DashboardSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

final class DashboardController extends Controller
{
    /**
     * Counts per lane and status, prevented dispute amount, override rate, sampling and the
     * latest evaluation.
     */
    public function summary(DashboardSummary $summary): JsonResponse
    {
        return new JsonResponse($summary->build());
    }
}
