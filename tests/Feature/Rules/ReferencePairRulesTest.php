<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Enums\LineCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * R07 (tindakan tidak cocok diagnosis) and R08 (item tanpa indikasi) against the test reference:
 * DX007 allows PR001 and indicates IT010, IT011 and IT045.
 */
final class ReferencePairRulesTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_procedure_not_allowed_for_the_diagnosis_is_severity_two(): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('PR001', LineCategory::Tindakan, 1, '500000'),
            $this->line('PR002', LineCategory::Tindakan, 1, '500000'),
        ]);

        $finding = $this->runRule($claim, 'R07');

        $this->assertSame(2, $finding?->severity);
        $this->assertSame(['PR002'], $finding->evidence['values']['procedure_codes']);
    }

    public function test_each_further_mismatch_raises_r07_severity(): void
    {
        $claim = $this->importClaim(['dx_code' => 'DX008'], [
            $this->line('PR001', LineCategory::Tindakan, 1, '500000'),
            $this->line('PR002', LineCategory::Tindakan, 1, '500000'),
        ]);

        $this->assertSame(3, $this->runRule($claim, 'R07')?->severity);
    }

    public function test_r07_ignores_allowed_and_unknown_procedures_and_unknown_diagnoses(): void
    {
        $this->assertNull($this->runRule($this->importClaim(lines: [
            $this->line('PR001', LineCategory::Tindakan, 1, '500000'),
            $this->line('PR999', LineCategory::Tindakan, 1, '500000'),
        ]), 'R07'));
        $this->assertNull($this->runRule($this->importClaim(['dx_code' => 'DX999'], [$this->line('PR002', LineCategory::Tindakan, 1, '500000')]), 'R07'));
    }

    public function test_unindicated_item_is_graded_by_its_share_of_the_total(): void
    {
        $claim = $this->importClaim(['dx_code' => 'DX008'], [
            $this->line('IT001', LineCategory::Kamar, 1, '800000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 1, '100000'),
            $this->line('IT011', LineCategory::Obat, 1, '100000'),
        ]);

        $finding = $this->runRule($claim, 'R08');

        $this->assertSame(2, $finding?->severity);
        $this->assertSame('10.00', $finding->evidence['values']['share_pct']);
        $this->assertSame('100000.00', $finding->evidence['values']['flagged_amount']);
    }

    public function test_unindicated_items_making_half_the_total_are_severity_five(): void
    {
        $claim = $this->importClaim(['dx_code' => 'DX008'], [
            $this->line('IT001', LineCategory::Kamar, 1, '100000', '2026-11-02 09:00:00'),
            $this->line('IT011', LineCategory::Obat, 1, '100000'),
        ]);

        $this->assertSame(5, $this->runRule($claim, 'R08')?->severity);
    }

    public function test_r08_ignores_indicated_items_and_other_categories(): void
    {
        $this->assertNull($this->runRule($this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 1, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 1, '100000'),
            $this->line('IT045', LineCategory::Penunjang, 1, '100000'),
        ]), 'R08'));
    }
}
