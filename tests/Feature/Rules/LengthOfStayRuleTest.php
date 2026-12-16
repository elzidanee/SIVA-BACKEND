<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * DX007 has a length-of-stay range of 1–5 days in the test reference.
 */
final class LengthOfStayRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function staysAboveMaximum(): array
    {
        return [
            '7 days, 0.4 over' => ['2026-11-08', 2],
            '10 days, 1.0 over' => ['2026-11-11', 3],
            '15 days, 2.0 over' => ['2026-11-16', 4],
            '16 days, 2.2 over' => ['2026-11-17', 5],
        ];
    }

    #[DataProvider('staysAboveMaximum')]
    public function test_stay_above_the_maximum_is_graded_by_excess(string $discharge, int $severity): void
    {
        $finding = $this->runRule($this->importClaim(['admission_date' => '2026-11-01', 'discharge_date' => $discharge]), 'R06');

        $this->assertSame($severity, $finding?->severity);
        $this->assertSame(5, $finding->evidence['values']['los_max']);
    }

    public function test_stay_below_the_minimum_is_severity_two(): void
    {
        $finding = $this->runRule($this->importClaim(['admission_date' => '2026-11-02', 'discharge_date' => '2026-11-02']), 'R06');

        $this->assertSame(2, $finding?->severity);
        $this->assertSame(0, $finding->evidence['values']['los']);
    }

    public function test_no_finding_inside_the_range_for_unknown_diagnoses_or_reversed_dates(): void
    {
        $this->assertNull($this->runRule($this->importClaim(['admission_date' => '2026-11-01', 'discharge_date' => '2026-11-06']), 'R06'));
        $this->assertNull($this->runRule($this->importClaim(['admission_date' => '2026-11-01', 'discharge_date' => '2026-11-30', 'dx_code' => 'DX999']), 'R06'));
        $this->assertNull($this->runRule($this->importClaim(['admission_date' => '2026-11-05', 'discharge_date' => '2026-11-01']), 'R06'));
    }
}
