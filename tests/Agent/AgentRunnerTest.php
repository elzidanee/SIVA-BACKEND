<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Memo\TemplateMemoWriter;
use App\Agent\Orchestrator\AgentRunner;
use App\Agent\Orchestrator\AgentRunStarter;
use App\Agent\Orchestrator\RunState;
use App\Agent\Planner\PlannedStep;
use App\Agent\Planner\Planner;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\ClaimStatus;
use App\Enums\LineCategory;
use App\Enums\RunStatus;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\Memo;
use App\Models\Proposal;
use App\Support\Exceptions\RunAlreadyActiveException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class AgentRunnerTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_rule_planner_runs_priority_memo_then_proposal(): void
    {
        [$claim, $run] = $this->investigatingClaimWithRun();

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(3, $run->step_count);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);

        $steps = AgentStep::query()->where('run_id', $run->id)->orderBy('seq')->get();
        $this->assertSame(range(1, 8), $steps->pluck('seq')->all());
        $this->assertSame(
            ['plan:', 'tool_call:calc_priority', 'tool_result:calc_priority', 'tool_call:draft_review_memo', 'tool_result:draft_review_memo', 'tool_call:propose_decision', 'tool_result:propose_decision', 'note:'],
            $steps->map(fn (AgentStep $step): string => $step->type->value.':'.$step->tool_name)->all(),
        );
        $this->assertSame(['ok'], $steps->pluck('status')->unique()->values()->all());

        $memo = Memo::query()->sole();
        $finding = $claim->currentFindings()->sole();
        $this->assertStringContainsString("[F-{$finding->id}]", $memo->body_md);
        $this->assertStringContainsString(TemplateMemoWriter::TEMPLATE_MARKER, $memo->body_md);
        foreach (['**Ringkasan**', '**Temuan**', '**Usulan**', '**Batasan**'] as $heading) {
            $this->assertStringContainsString($heading, $memo->body_md);
        }

        $proposal = Proposal::query()->sole();
        $this->assertSame($memo->id, $proposal->payload['memo_id']);
        $this->assertSame([$finding->id], $proposal->payload['finding_ids']);
        $this->assertSame('release', $proposal->payload['suggested_action']);
        $this->assertSame('agent', $proposal->created_by_type);
        $this->assertSame($run->id, (int) $proposal->created_by_id);
    }

    public function test_budget_exhaustion_proposes_hold_with_a_template_memo(): void
    {
        [$claim, $run] = $this->investigatingClaimWithRun();
        $run->forceFill(['max_steps' => 2])->save();

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::BudgetExhausted, $run->status);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);
        $this->assertSame('hold', Proposal::query()->sole()->payload['suggested_action']);
        $this->assertSame(2, Memo::query()->count());
    }

    public function test_tool_outside_the_allowlist_is_refused(): void
    {
        $this->usePlanner(new PlannedStep('delete_all_claims', [], 'injected'));
        [$claim, $run] = $this->investigatingClaimWithRun();

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Failed, $run->status);
        $this->assertStringContainsString('allowlist', (string) $run->error);
        $this->assertSame('rejected', AgentStep::query()->where('type', 'tool_call')->sole()->status);
        $this->assertSame(0, Proposal::query()->count());
        $this->assertSame(ClaimStatus::Investigating, $claim->refresh()->status);
    }

    public function test_arguments_that_break_the_schema_are_refused(): void
    {
        $this->usePlanner(new PlannedStep('run_rules', ['claim_id' => 'semua', 'sql' => 'drop table claims'], 'bad'));
        [, $run] = $this->investigatingClaimWithRun();

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Failed, $run->status);
        $this->assertSame(0, $run->step_count);
        $this->assertSame('rejected', AgentStep::query()->where('type', 'tool_call')->sole()->status);
    }

    public function test_a_tool_cannot_act_on_another_claim(): void
    {
        $other = $this->importClaim();
        $this->usePlanner(new PlannedStep('run_rules', ['claim_id' => $other->id], 'wrong claim'));
        [, $run] = $this->investigatingClaimWithRun();

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Failed, $run->status);
        $this->assertSame('error', AgentStep::query()->where('type', 'tool_result')->sole()->status);
        $this->assertSame(0, $other->findings()->count());
    }

    public function test_only_one_active_run_per_claim(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim();
        $claim->forceFill(['status' => ClaimStatus::Investigating])->save();

        app(AgentRunStarter::class)->start($claim);

        $this->expectException(RunAlreadyActiveException::class);
        app(AgentRunStarter::class)->start($claim);
    }

    /**
     * A lane B claim whose only finding is R10 (a medicine given after discharge), with every
     * document received, so the planner goes straight to scoring, memo and proposal.
     *
     * @return array{0: Claim, 1: AgentRun}
     */
    private function investigatingClaimWithRun(): array
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 2, '50000', '2026-11-09 09:00:00'),
        ]);
        app(ClaimAssessor::class)->triage($claim);

        return [$claim->refresh(), app(AgentRunStarter::class)->start($claim)];
    }

    private function usePlanner(PlannedStep $step): void
    {
        $this->app->instance(Planner::class, new class($step) implements Planner
        {
            public function __construct(private readonly PlannedStep $step) {}

            public function name(): string
            {
                return 'scripted';
            }

            public function next(RunState $state): PlannedStep
            {
                return $this->step;
            }
        });
    }
}
