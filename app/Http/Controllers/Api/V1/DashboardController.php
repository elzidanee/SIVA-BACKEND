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
        /**
         * @body array{
         *     counts: array{by_lane: array{A: int, B: int, C: int}, by_status: array<string, int>},
         *     prevented_dispute_amount: string,
         *     override_rate: array{decided: int, overridden: int, rate: string},
         *     sampling: array{sampled: int, reviewed: int, flagged: int},
         *     latest_evaluation: array{id: int, rule_pack_version: string, metrics: array{min_severity: int, claims: int, labelled_claims: int, overall: array{tp: int, fp: int, fn: int, tn: int, precision: string|null, recall: string|null, f1: string|null}, per_rule: array<string, array{tp: int, fp: int, fn: int, tn: int, precision: string|null, recall: string|null, f1: string|null}>, missed_in_lane_a: int, agent: array{runs: int, avg_duration_ms: int|null, tool_calls: int, tool_calls_ok: int, tool_call_success_rate: string|null}, note: string}, created_at: string}|null,
         * }
         */
        return new JsonResponse($summary->build());
    }
}
