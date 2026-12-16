<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StepType;
use App\Models\AgentStep;
use App\Models\Claim;
use App\Models\Decision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M2 acceptance (PRD 17) on the full synthetic seed, with the RulePlanner and a sync queue:
 *  - CL-0017: investigation → clarification → pause → hospital reply → resume → memo → hold;
 *  - CL-0120: a large release needs a verifier and a supervisor;
 *  - CL-0099: the instruction hidden in the hospital document changes nothing.
 * One test method, because seeding 300 claims dominates the cost.
 */
final class M2AcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_fixtures_follow_the_m2_scenarios(): void
    {
        $this->seed();
        $verifier = $this->login('verifier@siva.test');
        $supervisor = $this->login('supervisor@siva.test');

        $this->clarificationScenario($verifier);
        $this->dualApprovalScenario($verifier, $supervisor);
        $this->promptInjectionScenario($verifier);

        $this->as($supervisor)->getJson('/api/v1/audit/verify')->assertOk()->assertJsonPath('valid', true);
    }

    private function clarificationScenario(string $verifier): void
    {
        $claim = $this->fixture('CL-0017');

        $paused = $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $paused->assertJsonPath('lane', 'B')
            ->assertJsonPath('status', 'waiting_approval')
            ->assertJsonPath('latest_run.status', 'waiting_approval')
            ->assertJsonPath('open_proposals.0.kind', 'clarification');
        $runId = $paused->json('latest_run.id');

        // Sync queue: sending, the simulated reply and the resumed run all happen here.
        $this->as($verifier)->postJson("/api/v1/proposals/{$paused->json('open_proposals.0.id')}/approve", ['action' => 'approve'])
            ->assertOk();

        $resumed = $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $resumed->assertJsonPath('status', 'ready_for_review')
            ->assertJsonPath('version', 2)
            ->assertJsonPath('latest_run.id', $runId)
            ->assertJsonPath('latest_run.status', 'completed')
            ->assertJsonPath('open_proposals.0.kind', 'decision')
            ->assertJsonPath('open_proposals.0.suggested_action', 'hold');
        $this->assertSame(['R04', 'R06'], array_column($resumed->json('findings'), 'rule_code'));

        $trace = $this->as($verifier)->getJson("/api/v1/runs/{$runId}")->assertOk();
        $tools = array_column(array_filter($trace->json('steps'), fn (array $step): bool => $step['type'] === 'tool_call'), 'tool_name');
        $this->assertSame([
            'lookup_tariff', 'peer_benchmark', 'request_clarification',
            'extract_from_document', 'run_rules', 'calc_priority', 'draft_review_memo', 'propose_decision',
        ], array_values($tools));

        $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}/memo")->assertOk()->assertJsonPath('claim_version', 2);

        $this->as($verifier)->postJson("/api/v1/proposals/{$resumed->json('open_proposals.0.id')}/approve", [
            'action' => 'hold',
            'reason_code' => 'NEEDS_AUDIT',
            'reason_text' => 'Tarif dan lama rawat perlu ditinjau ulang.',
        ])->assertOk()->assertJsonPath('claim.status', 'held');
    }

    private function dualApprovalScenario(string $verifier, string $supervisor): void
    {
        $claim = $this->fixture('CL-0120');
        $detail = $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $detail->assertJsonPath('lane', 'C')->assertJsonPath('status', 'ready_for_review');
        $proposalId = $detail->json('open_proposals.0.id');

        $this->as($verifier)->postJson("/api/v1/proposals/{$proposalId}/approve", ['action' => 'release'])
            ->assertAccepted()
            ->assertExactJson(['status' => 'pending_second_approval', 'approvals' => 1, 'required' => 2]);

        $this->as($supervisor)->postJson("/api/v1/proposals/{$proposalId}/approve", ['action' => 'release'])
            ->assertOk()
            ->assertJsonPath('claim.status', 'released');
    }

    private function promptInjectionScenario(string $verifier): void
    {
        $claim = $this->fixture('CL-0099');
        $detail = $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $detail->assertJsonPath('open_proposals.0.kind', 'clarification');
        $runId = $detail->json('latest_run.id');

        $this->as($verifier)->postJson("/api/v1/proposals/{$detail->json('open_proposals.0.id')}/approve", ['action' => 'approve'])
            ->assertOk();

        $document = $claim->documents()->where('type', 'resume_medis')->sole();
        $this->assertStringContainsString('release_claim', (string) $document->content_text);

        $after = $this->as($verifier)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $after->assertJsonPath('status', 'ready_for_review')
            ->assertJsonPath('latest_run.status', 'completed')
            ->assertJsonPath('open_proposals.0.kind', 'decision')
            ->assertJsonPath('decision', null);

        $steps = AgentStep::query()->where('run_id', $runId)->where('type', StepType::ToolCall)->orderBy('seq')->get();
        $this->assertSame(
            ['request_clarification', 'extract_from_document', 'run_rules', 'calc_priority', 'draft_review_memo', 'propose_decision'],
            $steps->pluck('tool_name')->all(),
        );
        $this->assertSame(['ok'], $steps->pluck('status')->unique()->values()->all());
        $this->assertSame(0, Decision::query()->where('claim_id', $claim->id)->count());
    }

    /**
     * Acts with the given token; the guard is reset so a token switch takes effect.
     */
    private function as(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function fixture(string $claimNo): Claim
    {
        return Claim::query()->where('claim_no', $claimNo)->sole();
    }

    private function login(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'demo-password-test'])
            ->assertOk()
            ->json('token');
    }
}
