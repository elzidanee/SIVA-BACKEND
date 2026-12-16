<?php

declare(strict_types=1);

namespace Tests\Feature\Approval;

use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Jobs\TriageClaim;
use App\Models\Approval;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\Decision;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * Dual approval for large releases (PRD 11.3 step 6, 11.4, 13).
 */
final class DualApprovalTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private User $verifier;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->verifier = User::factory()->create();
        $this->supervisor = User::factory()->role(UserRole::Supervisor)->create();
    }

    public function test_a_large_release_waits_for_a_supervisor_then_executes(): void
    {
        [$claim, $proposal] = $this->largeClaimInReview();

        $this->approve($this->verifier, $proposal, 'release')
            ->assertAccepted()
            ->assertExactJson(['status' => 'pending_second_approval', 'approvals' => 1, 'required' => 2]);

        $this->assertSame(0, Decision::query()->count());
        $this->assertSame('proposed', $proposal->refresh()->status->value);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);

        $this->approve($this->supervisor, $proposal, 'release')
            ->assertOk()
            ->assertJsonPath('proposal.status', 'executed')
            ->assertJsonPath('decision.action', 'release')
            ->assertJsonPath('claim.status', 'released');

        $this->assertSame(2, Approval::query()->where('proposal_id', $proposal->id)->count());
        $this->assertSame(2, AuditLogEntry::query()->where('event', 'approval.recorded')->count());
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'decision.executed')->count());
    }

    public function test_the_same_user_cannot_approve_twice(): void
    {
        [, $proposal] = $this->largeClaimInReview();
        $this->approve($this->supervisor, $proposal, 'release')->assertAccepted();

        $this->approve($this->supervisor, $proposal, 'release')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertSame(1, Approval::query()->count());
    }

    public function test_a_verifier_cannot_be_the_second_approver(): void
    {
        [, $proposal] = $this->largeClaimInReview();
        $this->approve($this->verifier, $proposal, 'release')->assertAccepted();

        $this->approve(User::factory()->create(), $proposal, 'release')->assertForbidden();

        $this->assertSame(0, Decision::query()->count());
    }

    public function test_a_supervisor_first_still_needs_a_second_user(): void
    {
        [, $proposal] = $this->largeClaimInReview();

        $this->approve($this->supervisor, $proposal, 'release')
            ->assertAccepted()
            ->assertJsonPath('approvals', 1);

        $this->approve(User::factory()->role(UserRole::Admin)->create(), $proposal, 'release')
            ->assertOk()
            ->assertJsonPath('claim.status', 'released');
    }

    public function test_hold_on_a_large_claim_needs_one_approval(): void
    {
        [, $proposal] = $this->largeClaimInReview();

        $this->approve($this->verifier, $proposal, 'hold', ['reason_code' => 'NEEDS_AUDIT', 'reason_text' => 'Nilai besar perlu ditinjau.'])
            ->assertOk()
            ->assertJsonPath('claim.status', 'held');
    }

    public function test_a_release_below_the_threshold_needs_one_approval(): void
    {
        config(['siva.agent.max_clarification_cycles' => 0]);
        $claim = $this->importClaim(receiveDocuments: false);
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $this->approve($this->verifier, $claim->proposals()->sole(), 'release')
            ->assertOk()
            ->assertJsonPath('claim.status', 'released');
    }

    /**
     * @return array{0: Claim, 1: Proposal}
     */
    private function largeClaimInReview(): array
    {
        config(['siva.agent.max_clarification_cycles' => 0]);
        $claim = $this->importClaim(receiveDocuments: false);
        TriageClaim::dispatchSync($claim->id, $claim->version);
        config(['siva.thresholds.dual_approval' => $claim->refresh()->total_amount]);

        return [$claim, $claim->proposals()->sole()];
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function approve(User $user, Proposal $proposal, string $action, array $extra = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->postJson("/api/v1/proposals/{$proposal->id}/approve", ['action' => $action, ...$extra]);
    }
}
