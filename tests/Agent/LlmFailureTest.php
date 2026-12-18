<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Llm\BudgetedClient;
use App\Agent\Llm\FakeClient;
use App\Agent\Llm\LlmBudget;
use App\Agent\Llm\LlmClient;
use App\Agent\Llm\LlmUnavailableException;
use App\Agent\Orchestrator\AgentRunner;
use App\Agent\Orchestrator\AgentRunStarter;
use App\Agent\Planner\LlmPlanner;
use App\Agent\Planner\Planner;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\LineCategory;
use App\Enums\RunStatus;
use App\Jobs\ResumeAgentRun;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\AuditLogEntry;
use App\Models\Memo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * A slow or failing LLM must not stop a run (PRD 10.7, 15): the budget and circuit breaker send
 * every later step to its deterministic fallback, and a run whose job was killed is marked failed.
 */
final class LlmFailureTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private FakeClient $llm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->llm = new FakeClient;
        $this->app->instance(LlmClient::class, new BudgetedClient($this->llm, app(LlmBudget::class)));
        $this->app->bind(Planner::class, LlmPlanner::class);
    }

    public function test_after_the_llm_fails_no_later_step_calls_it(): void
    {
        $run = $this->queuedRun();
        $this->llm->pushFor('plan', new LlmUnavailableException('503'));

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertCount(1, $this->llm->calls(), 'memo drafting must not call the LLM after it failed');
        $this->assertSame('template', AgentStep::query()->where('tool_name', 'draft_review_memo')->where('type', 'tool_result')->sole()->output['source']);
        $this->assertTrue(Memo::query()->sole()->validated);
    }

    public function test_a_spent_time_budget_sends_the_rest_of_the_run_to_the_fallbacks(): void
    {
        config(['siva.agent.llm_budget_seconds' => 60]);
        $run = $this->queuedRun();
        $claimId = $run->claim_id;

        // The first planning call "takes" two minutes, then answers.
        $this->llm->pushFor('plan', function () use ($claimId): string {
            $this->travel(2)->minutes();

            return (string) json_encode(['tool' => 'calc_priority', 'args' => ['claim_id' => $claimId], 'reason' => 'Hitung skor.']);
        });

        $run = app(AgentRunner::class)->run($run);

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertCount(1, $this->llm->calls());
        $fallback = AgentStep::query()->where('type', 'fallback')->orderBy('seq')->first();
        $this->assertSame('llm_unavailable', $fallback->input['reason']);
        $this->assertSame(['calc_priority', 'draft_review_memo', 'propose_decision'], AgentStep::query()->where('type', 'tool_call')->orderBy('seq')->pluck('tool_name')->all());
    }

    public function test_the_budget_does_not_outlive_the_loop(): void
    {
        $budget = app(LlmBudget::class);
        $budget->start(60);
        $budget->markUnavailable('uji');
        $budget->stop();

        $budget->assertAvailable();
        $this->addToAssertionCount(1);
    }

    public function test_a_run_left_running_by_a_killed_job_is_failed_on_retry(): void
    {
        $run = $this->queuedRun();
        $run->forceFill(['status' => RunStatus::Running, 'started_at' => now()])->save();

        $job = (new RunAgent($run->id))->withFakeQueueInteractions();
        $job->job->attempts = 2;
        app()->call([$job, 'handle']);

        $run->refresh();
        $this->assertSame(RunStatus::Failed, $run->status);
        $this->assertStringContainsString('POST /claims/{id}/runs', (string) $run->error);
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'run.completed')->where('payload->status', 'failed')->count());

        // The claim is free again: a new run can start.
        Queue::fake([RunAgent::class]);
        $this->assertSame(RunStatus::Queued, app(AgentRunStarter::class)->start($run->claim)->status);
    }

    public function test_a_resume_left_running_by_a_killed_job_is_failed_on_retry(): void
    {
        $run = $this->queuedRun();
        $run->forceFill(['status' => RunStatus::Running])->save();

        $job = (new ResumeAgentRun($run->id, []))->withFakeQueueInteractions();
        $job->job->attempts = 2;
        app()->call([$job, 'handle']);

        $this->assertSame(RunStatus::Failed, $run->refresh()->status);
    }

    /**
     * A lane B claim (R10 only, all documents received) with a queued run.
     */
    private function queuedRun(): AgentRun
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 2, '50000', '2026-11-09 09:00:00'),
        ]);
        app(ClaimAssessor::class)->triage($claim);

        return app(AgentRunStarter::class)->start($claim->refresh());
    }
}
