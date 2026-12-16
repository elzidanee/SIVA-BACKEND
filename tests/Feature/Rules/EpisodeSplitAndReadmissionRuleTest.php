<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Models\Claim;
use App\Models\Member;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * R03 (pemecahan episode) and R11 (rawat ulang cepat), which share their history query.
 */
final class EpisodeSplitAndReadmissionRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    private int $memberId;

    private int $providerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->memberId = Member::factory()->create()->id;
        $this->providerId = Provider::factory()->create()->id;
        $this->stay('2026-10-01', '2026-10-04');
    }

    public function test_admission_on_the_discharge_day_is_a_split_of_severity_five(): void
    {
        $finding = $this->runRule($this->stay('2026-10-04', '2026-10-06'), 'R03');

        $this->assertSame(5, $finding?->severity);
        $this->assertSame(0, $finding->evidence['values'][0]['gap_hours']);
    }

    public function test_admission_a_day_after_discharge_is_a_split_of_severity_four(): void
    {
        $this->assertSame(4, $this->runRule($this->stay('2026-10-05', '2026-10-07'), 'R03')?->severity);
    }

    public function test_no_split_after_more_than_a_day_or_with_another_provider_or_diagnosis(): void
    {
        $this->assertNull($this->runRule($this->stay('2026-10-06', '2026-10-08'), 'R03'));
        $this->assertNull($this->runRule($this->stay('2026-10-04', '2026-10-06', providerId: Provider::factory()->create()->id), 'R03'));
        $this->assertNull($this->runRule($this->stay('2026-10-04', '2026-10-06', dxCode: 'DX008'), 'R03'));
    }

    public function test_split_pairs_are_not_reported_again_as_readmission(): void
    {
        $this->assertNull($this->runRule($this->stay('2026-10-04', '2026-10-06'), 'R11'));
    }

    public function test_readmission_within_seven_days_is_severity_three(): void
    {
        $finding = $this->runRule($this->stay('2026-10-09', '2026-10-11', dxCode: 'DX008'), 'R11');

        $this->assertSame(3, $finding?->severity);
        $this->assertSame(5, $finding->evidence['values'][0]['days_since_discharge']);
    }

    public function test_readmission_within_thirty_days_is_severity_two(): void
    {
        $this->assertSame(2, $this->runRule($this->stay('2026-11-03', '2026-11-05'), 'R11')?->severity);
    }

    public function test_no_readmission_after_thirty_days_or_for_another_member(): void
    {
        $this->assertNull($this->runRule($this->stay('2026-11-04', '2026-11-06'), 'R11'));
        $this->assertNull($this->runRule($this->importClaim([
            'admission_date' => '2026-10-09',
            'discharge_date' => '2026-10-11',
        ]), 'R11'));
    }

    private function stay(string $admission, string $discharge, ?int $providerId = null, string $dxCode = 'DX007'): Claim
    {
        return $this->importClaim([
            'member_id' => $this->memberId,
            'provider_id' => $providerId ?? $this->providerId,
            'admission_date' => $admission,
            'discharge_date' => $discharge,
            'dx_code' => $dxCode,
        ], []);
    }
}
