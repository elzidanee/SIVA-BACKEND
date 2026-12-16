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
 * anomaly is caught by its own rule, and the agent leaves lane B/C claims ready for review.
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
        $this->assertGreaterThanOrEqual(11, $labels->count());

        $highValue = Money::normalize((string) config('siva.thresholds.high_value'));

        foreach (Claim::query()->with('lines')->get() as $claim) {
            $sum = Money::add(...$claim->lines->pluck('amount')->all());
            $this->assertSame($claim->total_amount, $sum, "Total {$claim->claim_no} harus sama dengan jumlah baris.");

            if (! $labels->has($claim->id)) {
                $this->assertSame(Lane::A, $claim->lane, "{$claim->claim_no} bersih harus di lane A.");
                $this->assertSame(ClaimStatus::Cleared, $claim->status);
                $this->assertLessThan(0, Money::compare($claim->total_amount, $highValue));
                $this->assertSame(0, $claim->currentFindings()->count(), "{$claim->claim_no} bersih tidak boleh punya temuan.");

                continue;
            }

            $caught = $claim->currentFindings()->pluck('rule_code')->all();

            foreach ($labels[$claim->id] as $ruleCode) {
                $this->assertContains($ruleCode, $caught, "{$claim->claim_no} seharusnya tertangkap {$ruleCode}.");
            }

            if ($claim->lane !== Lane::A) {
                $this->assertSame(ClaimStatus::ReadyForReview, $claim->status, "{$claim->claim_no} harus siap ditinjau setelah agen berjalan.");
                $this->assertSame(1, $claim->proposals()->count());
            }
        }

        $this->assertTrue(app(AuditLog::class)->verify()['valid']);
    }
}
