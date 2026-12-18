<?php

declare(strict_types=1);

namespace App\Agent\Orchestrator;

use App\Agent\Llm\LlmBudget;
use App\Agent\Memo\TemplateMemoWriter;
use App\Agent\Planner\Planner;
use App\Agent\Tools\ToolContext;
use App\Agent\Tools\ToolRegistry;
use App\Agent\Validators\ToolInputValidator;
use App\Approval\ProposalService;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\ClaimStatus;
use App\Enums\DecisionAction;
use App\Enums\RunStatus;
use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\Finding;
use App\Models\Memo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * The agent loop (PRD 10.5): plan, validate, execute, log, repeat within the step budget.
 * Pauses after request_clarification and stops after propose_decision; on budget exhaustion it
 * proposes `hold` with a template memo.
 */
final class AgentRunner
{
    public function __construct(
        private readonly Planner $planner,
        private readonly ToolRegistry $tools,
        private readonly ToolInputValidator $validator,
        private readonly ProposalService $proposals,
        private readonly ClaimAssessor $assessor,
        private readonly TemplateMemoWriter $memoWriter,
        private readonly StepLogger $steps,
        private readonly LlmBudget $llmBudget,
    ) {}

    public function run(AgentRun $run): AgentRun
    {
        $run->forceFill([
            'status' => RunStatus::Running,
            'started_at' => $run->started_at ?? CarbonImmutable::now('UTC'),
        ])->save();

        $this->logStep($run, StepType::Plan, null, [
            'planner' => $this->planner->name(),
            'max_steps' => $run->max_steps,
            'tools' => array_keys($this->tools->all()),
        ], [], 'ok', 0);

        return $this->loop($run);
    }

    /**
     * Continues a run paused for clarification (PRD 10.6 butir 4): after the hospital answered,
     * with the documents it sent, or after the clarification was declined or expired.
     *
     * @param  list<int>  $receivedDocumentIds
     */
    public function resume(AgentRun $run, array $receivedDocumentIds = []): AgentRun
    {
        $answered = $run->status === RunStatus::WaitingClarification;

        DB::transaction(function () use ($run, $answered): void {
            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($run->claim_id)->lockForUpdate()->firstOrFail();

            if ($claim->status !== ClaimStatus::Investigating) {
                $claim->transitionTo(ClaimStatus::Investigating);
                $claim->save();
            }

            $run->forceFill([
                'status' => RunStatus::Running,
                'clarification_cycles' => $run->clarification_cycles + ($answered ? 1 : 0),
            ])->save();
        });

        $this->logStep($run, StepType::Note, null, [], $answered
            ? ['reason' => 'documents_received', 'received_document_ids' => array_values(array_map('intval', $receivedDocumentIds))]
            : ['reason' => 'clarification_declined'], 'ok', 0);

        return $this->loop($run);
    }

    private function loop(AgentRun $run): AgentRun
    {
        $this->llmBudget->start((int) config('siva.agent.llm_budget_seconds'));

        try {
            return $this->runSteps($run);
        } finally {
            $this->llmBudget->stop();
        }
    }

    private function runSteps(AgentRun $run): AgentRun
    {
        while ($run->step_count < $run->max_steps) {
            $state = RunState::load($run);
            $step = $this->planner->next($state);

            try {
                $result = $this->executeTool($run, $state->claim, $step->tool, $step->args, $step->reason);
            } catch (Throwable $exception) {
                return $this->fail($run, $exception);
            }

            if ($step->tool === 'request_clarification') {
                return $this->pause($run, $state->claim->id, (int) $result['proposal_id']);
            }

            if ($step->tool === 'propose_decision') {
                return $this->complete($run, $state->claim->id, RunStatus::Completed, ['proposal_id' => $result['proposal_id']]);
            }
        }

        return $this->exhaustBudget($run);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function executeTool(AgentRun $run, Claim $claim, string $toolName, array $args, string $reason): array
    {
        if (! $this->tools->has($toolName)) {
            $this->logStep($run, StepType::ToolCall, $toolName, $args, ['reason' => $reason], 'rejected', 0);

            throw new InvalidArgumentException("Tool '{$toolName}' tidak ada di allowlist.");
        }

        $tool = $this->tools->get($toolName);
        $inputErrors = $this->validator->validate($args, $tool->inputSchema());

        if ($inputErrors !== []) {
            $this->logStep($run, StepType::ToolCall, $toolName, $args, ['reason' => $reason, 'errors' => $inputErrors], 'rejected', 0);

            throw new InvalidArgumentException('Argumen tool tidak valid: '.implode('; ', $inputErrors));
        }

        $this->logStep($run, StepType::ToolCall, $toolName, $args, ['reason' => $reason, 'risk' => $tool->risk()], 'ok', 0);
        $run->increment('step_count');

        $startedAt = hrtime(true);

        try {
            $output = $tool->execute($args, new ToolContext($run, $claim));
        } catch (Throwable $exception) {
            $this->logStep($run, StepType::ToolResult, $toolName, ['claim_version' => $claim->version], ['error' => $exception->getMessage()], 'error', $this->elapsedMs($startedAt));

            throw $exception;
        }

        $latency = $this->elapsedMs($startedAt);
        $outputErrors = $this->validator->validate($output, $tool->outputSchema());

        if ($outputErrors !== []) {
            $this->logStep($run, StepType::ToolResult, $toolName, ['claim_version' => $claim->version], ['errors' => $outputErrors], 'error', $latency);

            throw new InvalidArgumentException('Keluaran tool tidak valid: '.implode('; ', $outputErrors));
        }

        $this->logStep($run, StepType::ToolResult, $toolName, ['claim_version' => $claim->version, 'args' => $args], $output, 'ok', $latency);

        return $output;
    }

    private function exhaustBudget(AgentRun $run): AgentRun
    {
        try {
            $claim = Claim::query()->findOrFail($run->claim_id);
            $assessment = $this->assessor->recalculate($claim);
            $claim->refresh();
            $findings = Finding::query()->whereKey($assessment->findingIds)->orderBy('rule_code')->orderBy('id')->get();

            $memo = Memo::query()->create([
                'claim_id' => $claim->id,
                'run_id' => $run->id,
                'claim_version' => $claim->version,
                'body_md' => $this->memoWriter->write($claim, $findings, DecisionAction::Hold),
                'validated' => true,
            ]);

            $proposal = $this->proposals->proposeDecision($claim, $memo->id, 'agent', $run->id, DecisionAction::Hold);
            $this->logStep($run, StepType::Note, null, [], ['reason' => 'budget_exhausted', 'proposal_id' => $proposal->id], 'ok', 0);
        } catch (Throwable $exception) {
            return $this->fail($run, $exception);
        }

        return $this->complete($run, $claim->id, RunStatus::BudgetExhausted, ['proposal_id' => $proposal->id]);
    }

    /**
     * request_clarification (R2) stops the run until a person decides (PRD 10.5).
     */
    private function pause(AgentRun $run, int $claimId, int $proposalId): AgentRun
    {
        DB::transaction(function () use ($run, $claimId): void {
            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($claimId)->lockForUpdate()->firstOrFail();
            $claim->transitionTo(ClaimStatus::WaitingApproval);
            $claim->save();
            $run->forceFill(['status' => RunStatus::WaitingApproval])->save();
        });

        $this->logStep($run, StepType::Note, null, [], ['status' => RunStatus::WaitingApproval->value, 'proposal_id' => $proposalId], 'ok', 0);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function complete(AgentRun $run, int $claimId, RunStatus $status, array $note): AgentRun
    {
        DB::transaction(function () use ($run, $claimId, $status): void {
            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($claimId)->lockForUpdate()->firstOrFail();
            $claim->transitionTo(ClaimStatus::ReadyForReview);
            $claim->save();

            $run->forceFill(['status' => $status, 'ended_at' => CarbonImmutable::now('UTC')])->save();
        });

        $this->logStep($run, StepType::Note, null, [], ['status' => $status->value, ...$note], 'ok', 0);

        return $run;
    }

    private function fail(AgentRun $run, Throwable $exception): AgentRun
    {
        $run->forceFill([
            'status' => RunStatus::Failed,
            'error' => mb_substr($exception->getMessage(), 0, 2000),
            'ended_at' => CarbonImmutable::now('UTC'),
        ])->save();

        return $run;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $output
     */
    private function logStep(AgentRun $run, StepType $type, ?string $toolName, array $input, array $output, string $status, int $latencyMs): void
    {
        $this->steps->log($run, $type, $toolName, $input, $output, $status, $latencyMs);
    }

    private function elapsedMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
