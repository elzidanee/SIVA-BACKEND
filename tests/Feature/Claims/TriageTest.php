<?php

declare(strict_types=1);

namespace Tests\Feature\Claims;

use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Enums\RunStatus;
use App\Jobs\RunAgent;
use App\Jobs\TriageClaim;
use App\Models\AgentRun;
use App\Models\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class TriageTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->tariff('IT001', 'K2', '300000.00', '390000.00');
        $this->tariff('IT010', 'K2', '50000.00', '65000.00');
    }

    public function test_clean_claim_is_cleared_in_lane_a_without_an_agent_run(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim();

        TriageClaim::dispatchSync($claim->id, $claim->version);
        $claim->refresh();

        $this->assertSame(ClaimStatus::Cleared, $claim->status);
        $this->assertSame(Lane::A, $claim->lane);
        $this->assertSame(0, $claim->score);
        $this->assertSame(64, strlen((string) $claim->evidence_hash));
        Queue::assertNotPushed(RunAgent::class);

        $audit = AuditLogEntry::query()->where('event', 'claim.triaged')->sole();
        $this->assertSame((string) $claim->id, $audit->subject_id);
        $this->assertSame('A', $audit->payload['lane']);
    }

    public function test_claim_with_missing_resume_goes_to_lane_b_and_starts_the_agent(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim(receiveDocuments: false);

        TriageClaim::dispatchSync($claim->id, $claim->version);
        $claim->refresh();

        $this->assertSame(ClaimStatus::Investigating, $claim->status);
        $this->assertSame(Lane::B, $claim->lane);
        $this->assertSame(6, $claim->score);
        $this->assertSame(['R09'], $claim->currentFindings()->pluck('rule_code')->all());

        $run = AgentRun::query()->where('claim_id', $claim->id)->sole();
        $this->assertSame(RunStatus::Queued, $run->status);
        Queue::assertPushed(RunAgent::class, fn (RunAgent $job): bool => $job->runId === $run->id);
    }

    public function test_triage_is_idempotent_per_claim_version(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim(receiveDocuments: false);

        TriageClaim::dispatchSync($claim->id, $claim->version);
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $this->assertSame(1, $claim->findings()->count());
        $this->assertSame(1, AgentRun::query()->where('claim_id', $claim->id)->count());
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'claim.triaged')->count());
    }

    public function test_high_value_claim_is_lane_c(): void
    {
        Queue::fake([RunAgent::class]);
        $claim = $this->importClaim([], [
            ['item_code' => 'IT001', 'category' => 'kamar', 'description' => 'Kamar', 'qty' => 60, 'unit_price' => '350000'],
        ]);

        TriageClaim::dispatchSync($claim->id, $claim->version);

        $this->assertSame('21000000.00', $claim->refresh()->total_amount);
        $this->assertSame(Lane::C, $claim->lane);
        $this->assertSame(ClaimStatus::Investigating, $claim->status);
    }
}
