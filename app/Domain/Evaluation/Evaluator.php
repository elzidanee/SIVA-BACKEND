<?php

declare(strict_types=1);

namespace App\Domain\Evaluation;

use App\Domain\Rules\RuleEngine;
use App\Enums\Lane;
use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\GroundTruth;
use Illuminate\Support\Facades\DB;

/**
 * Measures the rule engine against the seeded ground truth (PRD 16.5). A claim is predicted
 * anomalous for a rule when it has a current finding of that rule with severity ≥
 * `eval.min_severity`. Only code outside app/Agent may read ground_truth.
 */
final class Evaluator
{
    public const NOTE = 'Metrik ini hanya memvalidasi mekanisme terhadap anomali sintetis buatan sendiri, bukan akurasi di dunia nyata.';

    public function __construct(private readonly RuleEngine $rules) {}

    /**
     * @return array<string, mixed>
     */
    public function evaluate(): array
    {
        $minSeverity = (int) config('siva.eval.min_severity');

        /** @var array<int, list<string>> $actual claim id => labelled rule codes */
        $actual = GroundTruth::query()->get()
            ->mapWithKeys(fn (GroundTruth $truth): array => [(int) $truth->claim_id => array_values($truth->anomaly_types)])
            ->all();

        /** @var array<int, list<string>> $predicted claim id => rule codes found */
        $predicted = [];

        $rows = DB::table('findings')
            ->join('claims', fn ($join) => $join->on('claims.id', '=', 'findings.claim_id')->on('claims.version', '=', 'findings.claim_version'))
            ->where('findings.severity', '>=', $minSeverity)
            ->select('findings.claim_id', 'findings.rule_code')
            ->distinct()
            ->get();

        foreach ($rows as $row) {
            $predicted[(int) $row->claim_id][] = (string) $row->rule_code;
        }

        $claimIds = Claim::query()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $ruleCodes = $this->rules->activePack()->rules->pluck('code')->sort()->values()->all();

        $perRule = [];

        foreach ($ruleCodes as $code) {
            $perRule[$code] = $this->confusion(
                $claimIds,
                fn (int $id): bool => in_array($code, $actual[$id] ?? [], true),
                fn (int $id): bool => in_array($code, $predicted[$id] ?? [], true),
            );
        }

        $anomalousIds = array_keys(array_filter($actual, fn (array $codes): bool => $codes !== []));

        return [
            'min_severity' => $minSeverity,
            'claims' => count($claimIds),
            'labelled_claims' => count($anomalousIds),
            'overall' => $this->confusion(
                $claimIds,
                fn (int $id): bool => ($actual[$id] ?? []) !== [],
                fn (int $id): bool => ($predicted[$id] ?? []) !== [],
            ),
            'per_rule' => $perRule,
            'missed_in_lane_a' => $anomalousIds === [] ? 0 : Claim::query()->whereIn('id', $anomalousIds)->where('lane', Lane::A)->count(),
            'agent' => $this->agentMetrics(),
            'note' => self::NOTE,
        ];
    }

    /**
     * @param  list<int>  $claimIds
     * @param  callable(int): bool  $isActual
     * @param  callable(int): bool  $isPredicted
     * @return array{tp: int, fp: int, fn: int, tn: int, precision: string|null, recall: string|null, f1: string|null}
     */
    private function confusion(array $claimIds, callable $isActual, callable $isPredicted): array
    {
        $counts = ['tp' => 0, 'fp' => 0, 'fn' => 0, 'tn' => 0];

        foreach ($claimIds as $id) {
            $key = match ([$isActual($id), $isPredicted($id)]) {
                [true, true] => 'tp',
                [false, true] => 'fp',
                [true, false] => 'fn',
                default => 'tn',
            };
            $counts[$key]++;
        }

        $precision = self::ratio($counts['tp'], $counts['tp'] + $counts['fp']);
        $recall = self::ratio($counts['tp'], $counts['tp'] + $counts['fn']);
        $f1 = self::ratio(2 * $counts['tp'], 2 * $counts['tp'] + $counts['fp'] + $counts['fn']);

        return [...$counts, 'precision' => $precision, 'recall' => $recall, 'f1' => $f1];
    }

    /**
     * @return array{runs: int, avg_duration_ms: int|null, tool_calls: int, tool_calls_ok: int, tool_call_success_rate: string|null}
     */
    private function agentMetrics(): array
    {
        $finished = AgentRun::query()->whereNotNull('started_at')->whereNotNull('ended_at')->get(['started_at', 'ended_at']);
        $durations = $finished->map(fn (AgentRun $run): int => (int) $run->started_at->diffInMilliseconds($run->ended_at));

        $toolCalls = AgentStep::query()->where('type', StepType::ToolCall)->count();
        $toolCallsOk = AgentStep::query()->where('type', StepType::ToolCall)->where('status', 'ok')->count();

        return [
            'runs' => $finished->count(),
            'avg_duration_ms' => $durations->isEmpty() ? null : (int) round($durations->avg()),
            'tool_calls' => $toolCalls,
            'tool_calls_ok' => $toolCallsOk,
            'tool_call_success_rate' => self::ratio($toolCallsOk, $toolCalls),
        ];
    }

    /**
     * numerator / denominator rounded half up to four decimals; null when the denominator is zero.
     */
    private static function ratio(int $numerator, int $denominator): ?string
    {
        if ($denominator === 0) {
            return null;
        }

        return bcadd(bcdiv((string) $numerator, (string) $denominator, 8), '0.00005', 4);
    }
}
