<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Approval\AuditLog;
use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Models\Claim;
use App\Models\GroundTruth;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The full demo seed (PRD 16): 300 synthetic claims, clean claims land in lane A, every injected
 * anomaly is caught by its own rule, the fixed demo fixtures behave as designed, and the agent
 * leaves every lane B/C claim waiting for a human.
 */
final class SyntheticDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_claims_behave_as_designed(): void
    {
        $this->seed();

        $this->assertSame(300, Claim::query()->count());
        $this->assertSame(range(1, 300), Claim::query()->orderBy('claim_no')->pluck('claim_no')->map(fn (string $no): int => (int) substr($no, 3))->all());

        $labels = GroundTruth::query()->pluck('anomaly_types', 'claim_id');
        $highValue = Money::normalize((string) config('siva.thresholds.high_value'));
        $caughtByRule = [];

        foreach (Claim::query()->with('lines')->get() as $claim) {
            $this->assertSame($claim->total_amount, Money::add(...$claim->lines->pluck('amount')->all()), "Total {$claim->claim_no} harus sama dengan jumlah baris.");
            $found = $claim->currentFindings()->pluck('rule_code')->all();

            if (! $labels->has($claim->id)) {
                $this->assertSame(Lane::A, $claim->lane, "{$claim->claim_no} bersih harus di lane A.");
                $this->assertSame(ClaimStatus::Cleared, $claim->status);
                $this->assertLessThan(0, Money::compare($claim->total_amount, $highValue));
                $this->assertSame([], $found, "{$claim->claim_no} bersih tidak boleh punya temuan.");

                continue;
            }

            foreach ($labels[$claim->id] as $ruleCode) {
                $this->assertContains($ruleCode, $found, "{$claim->claim_no} seharusnya tertangkap {$ruleCode}.");
                $caughtByRule[$ruleCode] = ($caughtByRule[$ruleCode] ?? 0) + 1;
            }

            $this->assertSame([], array_diff($found, $labels[$claim->id]), "{$claim->claim_no} punya temuan di luar label.");

            if ($claim->lane !== Lane::A) {
                $this->assertContains($claim->status, [ClaimStatus::ReadyForReview, ClaimStatus::WaitingApproval], "{$claim->claim_no} harus menunggu manusia setelah agen berjalan.");
                $this->assertSame(1, $claim->proposals()->where('status', 'proposed')->count());
            }
        }

        ksort($caughtByRule);
        $this->assertSame(['R01', 'R02', 'R03', 'R04', 'R05', 'R06', 'R07', 'R08', 'R09', 'R10', 'R11', 'R12'], array_keys($caughtByRule));

        foreach ($caughtByRule as $ruleCode => $count) {
            $this->assertGreaterThanOrEqual(2, $count, "{$ruleCode} harus disuntikkan minimal dua kali.");
        }

        $this->assertFixtures();
        $this->assertTrue(app(AuditLog::class)->verify()['valid']);
    }

    private function assertFixtures(): void
    {
        $investigation = $this->claim('CL-0017');
        $this->assertSame(Lane::B, $investigation->lane);
        $this->assertSame(['R04', 'R06', 'R09'], $investigation->currentFindings()->orderBy('rule_code')->pluck('rule_code')->all());

        foreach (['CL-0042', 'CL-0043'] as $claimNo) {
            $this->assertSame(['R01'], $this->claim($claimNo)->currentFindings()->pluck('rule_code')->all());
        }

        $batch = $this->claim('CL-0063');
        $this->assertSame(Lane::A, $batch->lane);
        $this->assertFalse($batch->sampled);

        $sampled = $this->claim('CL-0071');
        $this->assertSame(Lane::A, $sampled->lane);
        $this->assertTrue($sampled->sampled);

        $this->assertSame(['R09'], $this->claim('CL-0099')->currentFindings()->pluck('rule_code')->all());

        $dualApproval = $this->claim('CL-0120');
        $this->assertSame(Lane::C, $dualApproval->lane);
        $this->assertGreaterThanOrEqual(0, Money::compare($dualApproval->total_amount, (string) config('siva.thresholds.dual_approval')));
        $this->assertSame(['R07', 'R08'], $dualApproval->currentFindings()->orderBy('rule_code')->pluck('rule_code')->all());
    }

    private function claim(string $claimNo): Claim
    {
        return Claim::query()->where('claim_no', $claimNo)->firstOrFail();
    }
}
