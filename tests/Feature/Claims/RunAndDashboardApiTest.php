<?php

declare(strict_types=1);

namespace Tests\Feature\Claims;

use App\Agent\Orchestrator\AgentRunner;
use App\Agent\Orchestrator\AgentRunStarter;
use App\Approval\ProposalService;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\ClaimStatus;
use App\Enums\LineCategory;
use App\Enums\RunStatus;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * POST /claims/{id}/runs, GET /runs/{id}, GET /claims/{id}/memo|proposals, GET /dashboard/summary.
 */
final class RunAndDashboardApiTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private User $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->verifier = User::factory()->create();
        $this->actingAs($this->verifier, 'sanctum');
    }

    public function test_a_cleared_claim_can_be_sent_to_the_agent_once(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->cleanClaim();
        $this->assertSame(ClaimStatus::Cleared, $claim->status);

        $response = $this->postJson("/api/v1/claims/{$claim->id}/runs")->assertAccepted();

        $response->assertJsonPath('claim_id', $claim->id)
            ->assertJsonPath('status', 'queued')
            ->assertJsonPath('steps', []);
        $this->assertSame(ClaimStatus::Investigating, $claim->refresh()->status);
        Queue::assertPushed(RunAgent::class, fn (RunAgent $job): bool => $job->runId === $response->json('id'));

        $this->postJson("/api/v1/claims/{$claim->id}/runs")
            ->assertConflict()
            ->assertJsonPath('code', 'RUN_ALREADY_ACTIVE');
    }

    public function test_a_claim_under_review_cannot_get_a_new_run(): void
    {
        $claim = $this->reviewedClaim();

        $this->postJson("/api/v1/claims/{$claim->id}/runs")
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_TRANSITION');
    }

    public function test_run_trace_can_be_polled_after_a_sequence_number(): void
    {
        $claim = $this->reviewedClaim();
        $run = AgentRun::query()->where('claim_id', $claim->id)->firstOrFail();

        $all = $this->getJson("/api/v1/runs/{$run->id}")->assertOk();
        $all->assertJsonPath('status', RunStatus::Completed->value)
            ->assertJsonPath('steps.0.seq', 1)
            ->assertJsonPath('steps.0.type', 'plan')
            ->assertJsonStructure(['id', 'claim_id', 'status', 'step_count', 'max_steps', 'clarification_cycles', 'llm_mode', 'error', 'started_at', 'ended_at', 'steps' => [['seq', 'type', 'tool_name', 'input', 'output', 'status', 'latency_ms', 'created_at']]]);

        $total = count($all->json('steps'));
        $later = $this->getJson("/api/v1/runs/{$run->id}?after_seq=".($total - 2))->assertOk();
        $this->assertSame([$total - 1, $total], array_column($later->json('steps'), 'seq'));

        $this->getJson('/api/v1/runs/999999')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_memo_and_proposals_of_a_claim(): void
    {
        $claim = $this->reviewedClaim();

        $this->getJson("/api/v1/claims/{$claim->id}/memo")->assertOk()
            ->assertJsonPath('claim_id', $claim->id)
            ->assertJsonPath('validated', true)
            ->assertJsonPath('source', 'template')
            ->assertJsonPath('claim_version', 1);

        $this->getJson("/api/v1/claims/{$claim->id}/proposals")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'decision')
            ->assertJsonPath('data.0.status', 'proposed')
            ->assertJsonPath('data.0.approvals', 0);

        $this->getJson("/api/v1/claims/{$this->cleanClaim()->id}/memo")->assertNotFound();
    }

    public function test_dashboard_summary(): void
    {
        $this->cleanClaim();
        $held = $this->reviewedClaim();
        $proposal = Proposal::query()->where('claim_id', $held->id)->firstOrFail();
        app(ProposalService::class)->approve($proposal, $this->verifier, 'hold', null, null);

        $response = $this->getJson('/api/v1/dashboard/summary')->assertOk();

        $response->assertJsonPath('counts.by_lane', ['A' => 1, 'B' => 1, 'C' => 0])
            ->assertJsonPath('counts.by_status.cleared', 1)
            ->assertJsonPath('counts.by_status.held', 1)
            ->assertJsonPath('prevented_dispute_amount', $held->refresh()->total_amount)
            ->assertJsonPath('override_rate', ['decided' => 1, 'overridden' => 1, 'rate' => '100.00'])
            ->assertJsonPath('sampling', ['sampled' => 0, 'reviewed' => 0, 'flagged' => 0])
            ->assertJsonPath('latest_evaluation', null);
    }

    private function cleanClaim(): Claim
    {
        $claim = $this->importClaim(lines: [$this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00')]);
        app(ClaimAssessor::class)->triage($claim);

        return $claim->refresh();
    }

    /**
     * A lane B claim (R10 only, all documents received) whose agent run has finished.
     */
    private function reviewedClaim(): Claim
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 2, '50000', '2026-11-09 09:00:00'),
        ]);
        app(ClaimAssessor::class)->triage($claim);
        app(AgentRunner::class)->run(app(AgentRunStarter::class)->start($claim->refresh()));

        return $claim->refresh();
    }
}
