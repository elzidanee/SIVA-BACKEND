<?php

declare(strict_types=1);

namespace App\Agent\Orchestrator;

use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\Finding;

/**
 * What the planner sees on each turn (PRD 10.4): finding codes, the tools already executed in this
 * run since the claim version last changed, and the remaining step budget.
 */
final readonly class RunState
{
    /**
     * @param  list<array{id: int, rule_code: string}>  $findings
     * @param  list<string>  $executedTools  successful tool names in order, current claim version only
     */
    public function __construct(
        public AgentRun $run,
        public Claim $claim,
        public array $findings,
        public array $executedTools,
        public int $remainingSteps,
    ) {}

    public static function load(AgentRun $run): self
    {
        $claim = Claim::query()->findOrFail($run->claim_id);

        $findings = Finding::query()
            ->where('claim_id', $claim->id)
            ->where('claim_version', $claim->version)
            ->orderBy('rule_code')
            ->orderBy('id')
            ->get(['id', 'rule_code'])
            ->map(fn (Finding $finding): array => ['id' => $finding->id, 'rule_code' => $finding->rule_code])
            ->all();

        $executedTools = AgentStep::query()
            ->where('run_id', $run->id)
            ->where('type', StepType::ToolResult)
            ->where('status', 'ok')
            ->orderBy('seq')
            ->get()
            ->filter(fn (AgentStep $step): bool => ($step->input['claim_version'] ?? null) === $claim->version)
            ->map(fn (AgentStep $step): string => (string) $step->tool_name)
            ->values()
            ->all();

        return new self($run, $claim, $findings, $executedTools, max(0, $run->max_steps - $run->step_count));
    }

    public function hasExecuted(string $tool): bool
    {
        return in_array($tool, $this->executedTools, true);
    }
}
