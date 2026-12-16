<?php

declare(strict_types=1);

namespace Tests\Feature\Approval;

use App\Approval\ApprovalRecorder;
use App\Approval\DecisionGate;
use App\Enums\ClaimStatus;
use App\Enums\DecisionAction;
use App\Enums\ProposalStatus;
use App\Enums\ReasonCode;
use App\Jobs\TriageClaim;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\Decision;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Exceptions\TamperedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * The mandatory approval tests of PRD 11.4, plus the additional cases listed there.
 */
final class ApprovalTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private User $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->verifier = User::factory()->create();
    }

    public function test_verifier_hold_executes_the_decision_and_locks_the_claim(): void
    {
        [$claim, $proposal] = $this->claimReadyForReview();

        $response = $this->approve($proposal, ['action' => 'hold', 'reason_code' => 'NEEDS_AUDIT', 'reason_text' => 'Tarif dan lama rawat perlu ditinjau ulang.']);

        $decision = Decision::query()->sole();
        $response->assertOk()
            ->assertJsonPath('proposal', ['id' => $proposal->id, 'status' => 'executed'])
            ->assertJsonPath('decision.id', $decision->id)
            ->assertJsonPath('decision.action', 'hold')
            ->assertJsonPath('decision.claim_version', 1)
            ->assertJsonPath('claim.id', $claim->id)
            ->assertJsonPath('claim.status', 'held');
        $this->assertNotNull($response->json('claim.locked_at'));

        $claim->refresh();
        $this->assertSame(ClaimStatus::Held, $claim->status);
        $this->assertTrue($claim->isLocked());
        $this->assertSame(ReasonCode::NeedsAudit->value, $decision->reason_code);
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'approval.recorded')->count());
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'decision.executed')->count());
        $this->artisan('audit:verify')->assertSuccessful();
    }

    /** PRD 11.4 #1: payload changed after it was proposed. */
    public function test_tampered_payload_is_refused_and_audited(): void
    {
        [$claim, $proposal] = $this->claimReadyForReview();
        $payload = $proposal->payload;
        $payload['suggested_action'] = 'release';
        DB::table('proposals')->where('id', $proposal->id)->update(['payload' => json_encode($payload)]);

        $this->approve($proposal, ['action' => 'release'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'TAMPERED');

        $this->assertFalse($claim->refresh()->isLocked());
        $this->assertSame(0, Decision::query()->count());
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'decision.tampered')->count());
    }

    /** PRD 11.4 #1: approval action changed after signing. */
    public function test_tampered_approval_action_is_refused_and_audited(): void
    {
        [, $proposal] = $this->claimReadyForReview();
        $approval = app(ApprovalRecorder::class)->record($proposal, $this->verifier, 'hold', null, null);
        DB::table('approvals')->where('id', $approval->id)->update(['action' => 'release']);

        try {
            app(DecisionGate::class)->execute($proposal);
            $this->fail('Persetujuan yang diubah seharusnya ditolak.');
        } catch (TamperedException $exception) {
            $this->assertSame('TAMPERED', $exception->errorCode());
        }

        $this->assertSame(0, Decision::query()->count());
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'decision.tampered')->count());
    }

    public function test_invalid_signature_is_refused(): void
    {
        [, $proposal] = $this->claimReadyForReview();
        $approval = app(ApprovalRecorder::class)->record($proposal, $this->verifier, 'hold', null, null);
        $forged = base64_encode(sodium_crypto_sign_detached($approval->approval_hash, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
        DB::table('approvals')->where('id', $approval->id)->update(['signature' => $forged]);

        $this->expectException(TamperedException::class);

        app(DecisionGate::class)->execute($proposal);
    }

    /** PRD 11.4 #2. */
    public function test_expired_proposal_is_gone(): void
    {
        [, $proposal] = $this->claimReadyForReview();
        $this->travel((int) config('siva.proposal_ttl_minutes') + 1)->minutes();

        $this->approve($proposal, ['action' => 'hold'])
            ->assertStatus(410)
            ->assertJsonPath('code', 'EXPIRED');

        $this->assertSame(ProposalStatus::Expired, $proposal->refresh()->status);
    }

    /** PRD 11.4 #3: claim version changed after the proposal. */
    public function test_proposal_for_an_older_claim_version_is_stale(): void
    {
        [$claim, $proposal] = $this->claimReadyForReview();
        $claim->forceFill(['version' => 2])->save();

        $this->approve($proposal, ['action' => 'hold'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'STALE_PROPOSAL');

        $this->assertSame(ProposalStatus::Superseded, $proposal->refresh()->status);
    }

    public function test_proposal_is_stale_when_evidence_changed_without_a_version_bump(): void
    {
        [$claim, $proposal] = $this->claimReadyForReview();
        DB::table('claim_lines')->where('claim_id', $claim->id)->limit(1)->update(['unit_price' => '1.00']);

        $this->approve($proposal, ['action' => 'hold'])->assertStatus(409)->assertJsonPath('code', 'STALE_PROPOSAL');
    }

    /** PRD 11.4 #4. */
    public function test_locked_claim_cannot_be_decided_again(): void
    {
        [$claim, $proposal] = $this->claimReadyForReview();
        $second = Proposal::query()->create([
            ...$proposal->only(['claim_id', 'kind', 'claim_version', 'payload', 'payload_hash', 'suggested_action', 'created_by_type', 'created_by_id']),
            'status' => ProposalStatus::Proposed,
            'expires_at' => now()->addHour(),
        ]);

        $this->approve($proposal, ['action' => 'hold'])->assertOk();

        $this->approve($second, ['action' => 'release'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CLAIM_LOCKED');
        $this->approve($proposal, ['action' => 'release'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PROPOSAL_NOT_OPEN');

        $this->assertSame(1, Decision::query()->where('claim_id', $claim->id)->count());
        $this->assertSame(ClaimStatus::Held, $claim->refresh()->status);
    }

    public function test_reject_requires_a_reason(): void
    {
        [, $proposal] = $this->claimReadyForReview();

        $this->approve($proposal, ['action' => 'reject'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors(['reason_text']);

        $this->approve($proposal, ['action' => 'reject', 'reason_code' => 'CODING_ERROR', 'reason_text' => 'pendek'])
            ->assertUnprocessable();

        $this->approve($proposal, ['action' => 'reject', 'reason_code' => 'CODING_ERROR', 'reason_text' => 'Kode diagnosis tidak sesuai resume medis.'])
            ->assertOk()
            ->assertJsonPath('claim.status', 'rejected');
    }

    public function test_action_must_fit_the_proposal_kind_and_reason_code_must_be_known(): void
    {
        [, $proposal] = $this->claimReadyForReview();

        $this->approve($proposal, ['action' => 'approve'])->assertUnprocessable()->assertJsonValidationErrors(['action']);
        $this->approve($proposal, ['action' => 'hold', 'reason_code' => 'FRAUD'])->assertUnprocessable()->assertJsonValidationErrors(['reason_code']);
        $this->assertSame(0, Decision::query()->count());
    }

    public function test_approval_requires_authentication(): void
    {
        [, $proposal] = $this->claimReadyForReview();

        $this->postJson("/api/v1/proposals/{$proposal->id}/approve", ['action' => 'hold'])
            ->assertUnauthorized();
    }

    /**
     * A lane B claim (missing medical resume) that went through triage and the agent. Clarification
     * is switched off so the agent proposes a decision straight away.
     *
     * @return array{0: Claim, 1: Proposal}
     */
    private function claimReadyForReview(): array
    {
        config(['siva.agent.max_clarification_cycles' => 0]);
        $claim = $this->importClaim(receiveDocuments: false);
        TriageClaim::dispatchSync($claim->id, $claim->version);
        $claim->refresh();

        $this->assertSame(ClaimStatus::ReadyForReview, $claim->status);
        $proposal = $claim->proposals()->sole();
        $this->assertSame(DecisionAction::Hold, $proposal->suggested_action);

        return [$claim, $proposal];
    }

    /**
     * @param  array<string, string>  $body
     */
    private function approve(Proposal $proposal, array $body): TestResponse
    {
        return $this->actingAs($this->verifier, 'sanctum')->postJson("/api/v1/proposals/{$proposal->id}/approve", $body);
    }
}
