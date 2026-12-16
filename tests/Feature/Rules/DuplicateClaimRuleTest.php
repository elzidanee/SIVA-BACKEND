<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Domain\Rules\RuleEngine;
use App\Domain\Rules\RuleFinding;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\Member;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class DuplicateClaimRuleTest extends TestCase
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
    }

    public function test_same_day_and_nearly_same_total_is_severity_five(): void
    {
        $original = $this->claim('2026-11-02', '1000000');
        $duplicate = $this->claim('2026-11-02', '1004000');

        $finding = $this->r01($duplicate);

        $this->assertNotNull($finding);
        $this->assertSame(5, $finding->severity);
        $this->assertSame([['claim_id' => $original->id, 'claim_no' => $original->claim_no]], $finding->evidence['refs']);
        $this->assertSame('0.39', $finding->evidence['values'][0]['amount_difference_pct']);
    }

    public function test_one_day_apart_is_severity_four(): void
    {
        $this->claim('2026-11-02', '1000000');

        $this->assertSame(4, $this->r01($this->claim('2026-11-03', '1000000'))?->severity);
    }

    public function test_same_day_but_more_than_half_percent_apart_is_severity_four(): void
    {
        $this->claim('2026-11-02', '1000000');

        $this->assertSame(4, $this->r01($this->claim('2026-11-02', '1008000'))?->severity);
    }

    public function test_no_finding_when_two_days_apart_or_more_than_one_percent_apart(): void
    {
        $this->claim('2026-11-02', '1000000');

        $this->assertNull($this->r01($this->claim('2026-11-04', '1000000')));
        $this->assertNull($this->r01($this->claim('2026-11-02', '1020000')));
    }

    public function test_no_finding_for_another_member_provider_or_diagnosis(): void
    {
        $this->claim('2026-11-02', '1000000');

        $this->assertNull($this->r01($this->importClaim([
            'provider_id' => $this->providerId,
            'admission_date' => '2026-11-02',
            'discharge_date' => '2026-11-04',
        ], $this->lines('1000000'))));
        $this->assertNull($this->r01($this->claim('2026-11-02', '1000000', 'DX008')));
    }

    private function claim(string $admission, string $kamarPrice, string $dxCode = 'DX007'): Claim
    {
        return $this->importClaim([
            'member_id' => $this->memberId,
            'provider_id' => $this->providerId,
            'admission_date' => $admission,
            'discharge_date' => '2026-11-06',
            'dx_code' => $dxCode,
        ], $this->lines($kamarPrice));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(string $price): array
    {
        return [['item_code' => 'IT001', 'category' => LineCategory::Kamar, 'description' => 'Kamar', 'qty' => 1, 'unit_price' => $price, 'performed_at' => '2026-11-02 09:00:00']];
    }

    private function r01(Claim $claim): ?RuleFinding
    {
        return app(RuleEngine::class)->runOnly($claim, ['R01'])[0]->finding ?? null;
    }
}
