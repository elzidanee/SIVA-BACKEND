<?php

declare(strict_types=1);

namespace App\Agent\Orchestrator;

use App\Enums\ProposalKind;
use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\Finding;
use App\Models\Proposal;

/**
 * What the planner sees on each turn (PRD 10.4): current findings, the tools already executed in
 * this run, documents received while the run was paused, clarification state and the remaining
 * step budget.
 */
final readonly class RunState
{
    /**
     * @param  list<array{id: int, rule_code: string, severity: int, evidence: array<string, mixed>}>  $findings
     * @param  list<string>  $executedTools  successful tool names in order, current claim version only
     * @param  list<array{tool: string, args: array<string, mixed>}>  $executedInRun  successful tool calls of the whole run
     * @param  list<int>  $pendingDocumentIds  documents received during the run and not yet extracted
     */
    public function __construct(
        public AgentRun $run,
        public Claim $claim,
        public array $findings,
        public array $executedTools,
        public array $executedInRun,
        public array $pendingDocumentIds,
        public bool $documentsReceivedInRun,
        public bool $clarificationRequestedForVersion,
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
            ->get(['id', 'rule_code', 'severity', 'evidence'])
            ->map(fn (Finding $finding): array => [
                'id' => $finding->id,
                'rule_code' => $finding->rule_code,
                'severity' => $finding->severity,
                'evidence' => $finding->evidence,
            ])
            ->all();

        $steps = AgentStep::query()->where('run_id', $run->id)->orderBy('seq')->get();
        $results = $steps->filter(fn (AgentStep $step): bool => $step->type === StepType::ToolResult && $step->status === 'ok');

        $executedTools = $results
            ->filter(fn (AgentStep $step): bool => ($step->input['claim_version'] ?? null) === $claim->version)
            ->map(fn (AgentStep $step): string => (string) $step->tool_name)
            ->values()
            ->all();

        $executedInRun = $results
            ->map(fn (AgentStep $step): array => ['tool' => (string) $step->tool_name, 'args' => $step->input['args'] ?? []])
            ->values()
            ->all();

        $received = $steps
            ->filter(fn (AgentStep $step): bool => $step->type === StepType::Note && isset($step->output['received_document_ids']))
            ->flatMap(fn (AgentStep $step): array => $step->output['received_document_ids'])
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        $extracted = collect($executedInRun)
            ->filter(fn (array $call): bool => $call['tool'] === 'extract_from_document')
            ->map(fn (array $call): int => (int) ($call['args']['document_id'] ?? 0));

        $clarificationRequested = Proposal::query()
            ->where('claim_id', $claim->id)
            ->where('kind', ProposalKind::Clarification)
            ->where('claim_version', $claim->version)
            ->where('created_by_type', 'agent')
            ->where('created_by_id', $run->id)
            ->exists();

        return new self(
            $run,
            $claim,
            $findings,
            $executedTools,
            $executedInRun,
            $received->diff($extracted)->values()->all(),
            $received->isNotEmpty(),
            $clarificationRequested,
            max(0, $run->max_steps - $run->step_count),
        );
    }

    public function hasExecuted(string $tool): bool
    {
        return in_array($tool, $this->executedTools, true);
    }

    public function hasExecutedInRun(string $tool): bool
    {
        return in_array($tool, array_column($this->executedInRun, 'tool'), true);
    }

    /**
     * @return array{id: int, rule_code: string, severity: int, evidence: array<string, mixed>}|null
     */
    public function finding(string $ruleCode): ?array
    {
        foreach ($this->findings as $finding) {
            if ($finding['rule_code'] === $ruleCode) {
                return $finding;
            }
        }

        return null;
    }

    public function hasAnyFinding(string ...$ruleCodes): bool
    {
        return array_intersect($ruleCodes, array_column($this->findings, 'rule_code')) !== [];
    }

    public function canRequestClarification(): bool
    {
        return ! $this->clarificationRequestedForVersion
            && $this->run->clarification_cycles < (int) config('siva.agent.max_clarification_cycles');
    }

    /**
     * The state summary sent to an LLM planner (PRD 10.4): finding IDs and codes, steps done,
     * allowed tools and remaining budget. No document text and no personal data.
     *
     * @param  list<string>  $allowedTools
     * @return array<string, mixed>
     */
    public function summary(array $allowedTools): array
    {
        return [
            'claim_id' => $this->claim->id,
            'claim_version' => $this->claim->version,
            'claim_status' => $this->claim->status->value,
            'findings' => array_map(fn (array $finding): array => [
                'id' => $finding['id'],
                'rule_code' => $finding['rule_code'],
                'severity' => $finding['severity'],
            ], $this->findings),
            'executed_this_version' => $this->executedTools,
            'executed_in_run' => $this->executedInRun,
            'pending_document_ids' => $this->pendingDocumentIds,
            'clarification_allowed' => $this->canRequestClarification(),
            'clarification_cycles' => $this->run->clarification_cycles,
            'allowed_tools' => $allowedTools,
            'remaining_steps' => $this->remainingSteps,
        ];
    }
}
