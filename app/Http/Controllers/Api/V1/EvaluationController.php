<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Jobs\ComputeEvaluation;
use App\Models\EvalRun;
use App\Models\User;
use App\Support\IsoTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvaluationController extends Controller
{
    /**
     * The latest evaluation: precision, recall and F1 overall and per rule, lane A misses and agent
     * metrics (supervisor and admin).
     */
    public function latest(): JsonResponse
    {
        Gate::authorize(Ability::ViewEvaluation->value);

        $run = EvalRun::query()->latest('id')->first();

        if ($run === null) {
            throw new NotFoundHttpException('Belum ada hasil evaluasi.');
        }

        /**
         * @body array{
         *     id: int,
         *     rule_pack_version: string,
         *     metrics: array{min_severity: int, claims: int, labelled_claims: int, overall: array{tp: int, fp: int, fn: int, tn: int, precision: string|null, recall: string|null, f1: string|null}, per_rule: array<string, array{tp: int, fp: int, fn: int, tn: int, precision: string|null, recall: string|null, f1: string|null}>, missed_in_lane_a: int, agent: array{runs: int, avg_duration_ms: int|null, tool_calls: int, tool_calls_ok: int, tool_call_success_rate: string|null}, note: string},
         *     created_at: string,
         * }
         */
        return new JsonResponse([
            'id' => $run->id,
            'rule_pack_version' => $run->rule_pack_version,
            'metrics' => $run->metrics,
            'created_at' => IsoTime::format($run->created_at),
        ]);
    }

    /**
     * Queues a new evaluation (admin, 202).
     */
    public function run(Request $request): JsonResponse
    {
        Gate::authorize(Ability::RunEvaluation->value);

        /** @var User $user */
        $user = $request->user();
        ComputeEvaluation::dispatch($user->id);

        return new JsonResponse(['status' => 'queued'], 202);
    }
}
