<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Enums\LineCategory;
use App\Models\Claim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class PeerTotalRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_total_above_every_peer_is_severity_five(): void
    {
        $this->peers(10);

        $finding = $this->runRule($this->claimWithTotal('5000000'), 'R05');

        $this->assertSame(5, $finding?->severity);
        $this->assertSame('100.00', $finding->evidence['values']['percentile']);
        $this->assertSame(10, $finding->evidence['values']['peer_count']);
    }

    public function test_percentile_between_95_and_98_is_severity_three(): void
    {
        $this->peers(20);
        $this->claimWithTotal('6000000');

        $finding = $this->runRule($this->claimWithTotal('5000000'), 'R05');

        $this->assertSame('95.23', $finding?->evidence['values']['percentile']);
        $this->assertSame(3, $finding->severity);
    }

    public function test_no_finding_below_the_95th_percentile(): void
    {
        $this->peers(10);
        $this->claimWithTotal('6000000');

        $this->assertNull($this->runRule($this->claimWithTotal('5000000'), 'R05'));
    }

    public function test_no_finding_with_fewer_than_ten_peers_or_peers_of_another_class(): void
    {
        $this->peers(9);
        $this->claimWithTotal('100000', 'K3');

        $this->assertNull($this->runRule($this->claimWithTotal('5000000'), 'R05'));
    }

    private function peers(int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $this->claimWithTotal((string) (1000000 + $index * 1000));
        }
    }

    private function claimWithTotal(string $total, string $roomClass = 'K2'): Claim
    {
        return $this->importClaim(['room_class' => $roomClass], [$this->line('IT001', LineCategory::Kamar, 1, $total, '2026-11-02 09:00:00')]);
    }
}
