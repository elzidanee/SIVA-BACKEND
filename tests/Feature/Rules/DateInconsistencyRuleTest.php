<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Enums\LineCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * The default test claim stays from 2026-11-02 to 2026-11-05.
 */
final class DateInconsistencyRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_discharge_before_admission_is_severity_five(): void
    {
        $finding = $this->runRule($this->importClaim(['admission_date' => '2026-11-05', 'discharge_date' => '2026-11-02'], []), 'R10');

        $this->assertSame(5, $finding?->severity);
    }

    public function test_line_outside_the_stay_is_severity_four(): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('IT010', LineCategory::Obat, 1, '50000', '2026-11-01 23:00:00'),
            $this->line('IT011', LineCategory::Obat, 1, '50000', '2026-11-07 09:00:00'),
        ]);

        $finding = $this->runRule($claim, 'R10');

        $this->assertSame(4, $finding?->severity);
        $this->assertCount(2, $finding->evidence['claim_line_ids']);
    }

    public function test_no_finding_inside_the_stay_with_one_day_tolerance_or_without_a_date(): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('IT010', LineCategory::Obat, 1, '50000', '2026-11-02 00:00:00'),
            $this->line('IT011', LineCategory::Obat, 1, '50000', '2026-11-06 23:00:00'),
            $this->line('IT012', LineCategory::Obat, 1, '50000', null),
        ]);

        $this->assertNull($this->runRule($claim, 'R10'));
    }
}
