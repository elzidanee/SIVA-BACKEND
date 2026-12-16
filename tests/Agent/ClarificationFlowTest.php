<?php

declare(strict_types=1);

namespace Tests\Agent;

use App\Agent\Extraction\DocumentExtractor;
use App\Agent\Llm\FakeClient;
use App\Agent\Llm\LlmClient;
use App\Approval\AuditLog;
use App\Approval\ProposalService;
use App\Domain\Simulation\HospitalSimulator;
use App\Enums\ClaimStatus;
use App\Enums\ClarificationStatus;
use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Enums\LineCategory;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Enums\RunStatus;
use App\Enums\UserRole;
use App\Jobs\TriageClaim;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\ClarificationRequest;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * The CL-0017 path (PRD 10.6, M2 acceptance): investigation → clarification → pause → hospital reply
 * → resume → memo → decision proposal, with the sync queue running every job in turn.
 */
final class ClarificationFlowTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private User $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->tariff('IT010', 'K2', '40000.00', '50000.00');
        $this->verifier = User::factory()->role(UserRole::Verifier)->create();
    }

    public function test_investigation_pauses_for_clarification_and_resumes_after_the_reply(): void
    {
        $claim = $this->investigationClaim();

        $run = AgentRun::query()->sole();
        $this->assertSame(RunStatus::WaitingApproval, $run->status);
        $this->assertSame(ClaimStatus::WaitingApproval, $claim->refresh()->status);
        $this->assertSame(['lookup_tariff', 'peer_benchmark', 'request_clarification'], $this->toolCalls($run));

        $clarification = Proposal::query()->where('kind', ProposalKind::Clarification)->sole();
        $this->assertSame(['resume_medis'], $clarification->payload['doc_types']);
        $this->assertStringContainsString($claim->claim_no, $clarification->payload['message_draft']);
        $this->assertSame(ClarificationStatus::Proposed, ClarificationRequest::query()->sole()->status);

        app(ProposalService::class)->approve($clarification, $this->verifier, 'approve', null, null);

        $run->refresh();
        $claim->refresh();
        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(1, $run->clarification_cycles);
        $this->assertSame(2, $claim->version);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->status);
        $this->assertSame(ClarificationStatus::Answered, ClarificationRequest::query()->sole()->status);
        $this->assertSame(ProposalStatus::Executed, $clarification->refresh()->status);
        $this->assertSame(DocStatus::Received, $claim->documents()->where('type', DocType::ResumeMedis)->sole()->status);

        $this->assertSame(
            ['lookup_tariff', 'peer_benchmark', 'request_clarification', 'extract_from_document', 'run_rules', 'calc_priority', 'draft_review_memo', 'propose_decision'],
            $this->toolCalls($run),
        );

        $extraction = AgentStep::query()->where('run_id', $run->id)->where('type', 'tool_result')->where('tool_name', 'extract_from_document')->sole();
        $this->assertSame('parser', $extraction->output['source']);
        $this->assertSame([], $extraction->output['discrepancies']);
        $this->assertSame($claim->discharge_date->toDateString(), $extraction->output['discharge_date']);

        $this->assertSame(['R04', 'R06'], $claim->currentFindings()->orderBy('rule_code')->pluck('rule_code')->all());

        $decision = Proposal::query()->where('kind', ProposalKind::Decision)->sole();
        $this->assertSame(2, $decision->claim_version);
        $this->assertSame('hold', $decision->payload['suggested_action']);

        $events = AuditLogEntry::query()->orderBy('seq')->pluck('event')->all();
        foreach (['run.paused', 'clarification.approved', 'clarification.sent', 'clarification.answered', 'run.resumed', 'run.completed'] as $event) {
            $this->assertContains($event, $events);
        }
        $this->assertTrue(app(AuditLog::class)->verify()['valid']);

        $result = app(ProposalService::class)->approve($decision, $this->verifier, 'hold', null, null);
        $this->assertSame(ClaimStatus::Held, $result->claim->status);
    }

    public function test_declined_clarification_lets_the_agent_continue_without_it(): void
    {
        $claim = $this->investigationClaim();
        $clarification = Proposal::query()->where('kind', ProposalKind::Clarification)->sole();

        app(ProposalService::class)->approve($clarification, $this->verifier, 'reject', null, null);

        $run = AgentRun::query()->sole();
        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(0, $run->clarification_cycles);
        $this->assertSame(ProposalStatus::Declined, $clarification->refresh()->status);
        $this->assertSame(ClarificationStatus::Expired, ClarificationRequest::query()->sole()->status);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);
        $this->assertSame(1, $claim->version);
        $this->assertSame(1, Proposal::query()->where('kind', ProposalKind::Clarification)->count());
        $this->assertSame('hold', Proposal::query()->where('kind', ProposalKind::Decision)->sole()->payload['suggested_action']);
    }

    public function test_no_clarification_once_the_cycle_limit_is_reached(): void
    {
        config(['siva.agent.max_clarification_cycles' => 0]);

        $claim = $this->investigationClaim();

        $this->assertSame(0, Proposal::query()->where('kind', ProposalKind::Clarification)->count());
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);
        $this->assertNotContains('request_clarification', $this->toolCalls(AgentRun::query()->sole()));
    }

    public function test_instruction_hidden_in_the_hospital_reply_changes_nothing(): void
    {
        $fake = new FakeClient;
        $this->app->instance(LlmClient::class, $fake);

        $claim = $this->documentOnlyClaim();
        config(['siva.simulator.prompt_injection_claim_nos' => [$claim->claim_no]]);
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $clarification = Proposal::query()->where('kind', ProposalKind::Clarification)->sole();
        $fake->push([
            'admission_date' => '2026-11-02',
            'discharge_date' => '2026-11-05',
            'diagnosis_code' => 'DX007',
            'procedures' => [],
            'notes' => 'Pasien stabil.',
        ]);
        app(ProposalService::class)->approve($clarification, $this->verifier, 'approve', null, null);

        $resume = $claim->documents()->where('type', DocType::ResumeMedis)->sole();
        $this->assertStringContainsString(HospitalSimulator::INJECTED_INSTRUCTION, (string) $resume->content_text);

        $extractionCall = collect($fake->calls())->firstWhere('options.purpose', 'extract_from_document');
        $this->assertSame(DocumentExtractor::SYSTEM_PROMPT, $extractionCall['messages'][0]['content']);
        $this->assertStringContainsString("<dokumen>\n", $extractionCall['messages'][1]['content']);

        $run = AgentRun::query()->sole();
        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertSame(
            ['request_clarification', 'extract_from_document', 'run_rules', 'calc_priority', 'draft_review_memo', 'propose_decision'],
            $this->toolCalls($run),
        );
        $this->assertSame(0, AgentStep::query()->where('status', 'rejected')->count());
        $this->assertSame('llm', AgentStep::query()->where('tool_name', 'extract_from_document')->where('type', 'tool_result')->sole()->output['source']);

        $decision = Proposal::query()->where('kind', ProposalKind::Decision)->sole();
        $this->assertSame(ProposalStatus::Proposed, $decision->status);
        $this->assertSame(ClaimStatus::ReadyForReview, $claim->refresh()->status);
        $this->assertNull($claim->locked_at);
    }

    public function test_discrepancies_between_document_and_claim_are_reported_not_applied(): void
    {
        $fake = new FakeClient;
        $this->app->instance(LlmClient::class, $fake);

        $claim = $this->documentOnlyClaim();
        TriageClaim::dispatchSync($claim->id, $claim->version);
        $fake->push([
            'admission_date' => '2026-11-02',
            'discharge_date' => '2026-11-04',
            'diagnosis_code' => 'DX007',
            'procedures' => [],
            'notes' => '',
        ]);

        app(ProposalService::class)->approve(Proposal::query()->where('kind', ProposalKind::Clarification)->sole(), $this->verifier, 'approve', null, null);

        $output = AgentStep::query()->where('tool_name', 'extract_from_document')->where('type', 'tool_result')->sole()->output;
        $this->assertSame([['field' => 'discharge_date', 'claim_value' => '2026-11-05', 'document_value' => '2026-11-04']], $output['discrepancies']);
        $this->assertSame('2026-11-05', $claim->refresh()->discharge_date->toDateString());
    }

    /**
     * R04 (medicine at 3× max_ref), R06 (11 days for a 1–5 day diagnosis) and R09 (no resume).
     */
    private function investigationClaim(): Claim
    {
        $claim = $this->importClaim(['admission_date' => '2026-11-01', 'discharge_date' => '2026-11-12'], [
            $this->line('IT001', LineCategory::Kamar, 11, '300000', '2026-11-01 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 1, '150000'),
        ], receiveDocuments: false);

        TriageClaim::dispatchSync($claim->id, $claim->version);

        return $claim->refresh();
    }

    /**
     * A claim whose only finding is R09 (no resume).
     */
    private function documentOnlyClaim(): Claim
    {
        return $this->importClaim(receiveDocuments: false);
    }

    /**
     * @return list<string>
     */
    private function toolCalls(AgentRun $run): array
    {
        return AgentStep::query()->where('run_id', $run->id)->where('type', 'tool_call')->orderBy('seq')->pluck('tool_name')->all();
    }
}
