<?php

declare(strict_types=1);

namespace Tests\Feature\Approval;

use App\Domain\Claims\ClaimAssessor;
use App\Enums\ClaimStatus;
use App\Enums\LineCategory;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\Decision;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * Lane A batch release (PRD 11.2, 11.3, 14.2).
 */
final class BatchReleaseTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->actingAs(User::factory()->create(), 'sanctum');
    }

    public function test_lane_a_lists_eligible_and_sampled_claims_apart(): void
    {
        $first = $this->clearedClaim();
        $second = $this->clearedClaim();
        $sampled = $this->clearedClaim(sampled: true);

        $response = $this->getJson('/api/v1/batch/lane-a')->assertOk();

        $this->assertSame([$first->id, $second->id], array_column($response->json('eligible.claims'), 'id'));
        $response->assertJsonPath('eligible.count', 2)
            ->assertJsonPath('eligible.total_amount', '1800000.00')
            ->assertJsonPath('sampled.count', 1)
            ->assertJsonPath('sampled.claims.0.id', $sampled->id)
            ->assertJsonPath('open_proposal', null);
    }

    public function test_a_batch_is_proposed_approved_and_released_claim_by_claim(): void
    {
        $first = $this->clearedClaim();
        $second = $this->clearedClaim();
        $sampled = $this->clearedClaim(sampled: true);

        $proposal = $this->postJson('/api/v1/batch/lane-a/proposals')->assertCreated();
        $proposal->assertJsonPath('kind', 'batch_release')
            ->assertJsonPath('claim_id', null)
            ->assertJsonPath('suggested_action', 'release')
            ->assertJsonCount(2, 'payload.items');
        $this->getJson('/api/v1/batch/lane-a')->assertJsonPath('open_proposal.id', $proposal->json('id'));

        $this->postJson("/api/v1/proposals/{$proposal->json('id')}/approve", ['action' => 'hold'])
            ->assertUnprocessable();

        $this->postJson("/api/v1/proposals/{$proposal->json('id')}/approve", ['action' => 'release'])
            ->assertOk()
            ->assertJsonPath('proposal.status', 'executed')
            ->assertJsonPath('released_claim_ids', [$first->id, $second->id]);

        $this->assertSame(ClaimStatus::Released, $first->refresh()->status);
        $this->assertNotNull($first->locked_at);
        $this->assertSame(ClaimStatus::Released, $second->refresh()->status);
        $this->assertSame(ClaimStatus::Cleared, $sampled->refresh()->status);
        $this->assertSame(2, Decision::query()->where('proposal_id', $proposal->json('id'))->count());
        $this->assertSame(2, AuditLogEntry::query()->where('event', 'decision.executed')->count());
    }

    public function test_sampled_or_unknown_claims_are_refused(): void
    {
        $sampled = $this->clearedClaim(sampled: true);

        $this->postJson('/api/v1/batch/lane-a/proposals', ['claim_ids' => [$sampled->id]])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $this->postJson('/api/v1/batch/lane-a/proposals')->assertUnprocessable();
        $this->assertSame(0, Proposal::query()->count());
    }

    public function test_a_changed_claim_makes_the_batch_stale(): void
    {
        $claim = $this->clearedClaim();
        $proposal = $this->postJson('/api/v1/batch/lane-a/proposals', ['claim_ids' => [$claim->id]])->assertCreated();

        $claim->forceFill(['version' => 2])->save();

        $this->postJson("/api/v1/proposals/{$proposal->json('id')}/approve", ['action' => 'release'])
            ->assertConflict()
            ->assertJsonPath('code', 'STALE_PROPOSAL');
        $this->assertSame(0, Decision::query()->count());
    }

    public function test_a_new_batch_supersedes_the_open_one(): void
    {
        $this->clearedClaim();
        $old = $this->postJson('/api/v1/batch/lane-a/proposals')->assertCreated();

        $this->postJson('/api/v1/batch/lane-a/proposals')->assertCreated();

        $this->assertSame('superseded', Proposal::query()->findOrFail($old->json('id'))->status->value);
    }

    private function clearedClaim(bool $sampled = false): Claim
    {
        $claim = $this->importClaim(lines: [$this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00')]);
        app(ClaimAssessor::class)->triage($claim);
        $claim->refresh()->forceFill(['sampled' => $sampled])->save();
        $this->assertSame(ClaimStatus::Cleared, $claim->status);

        return $claim;
    }
}
