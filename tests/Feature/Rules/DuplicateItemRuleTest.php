<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Enums\LineCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class DuplicateItemRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_same_item_date_and_price_twice_is_severity_three(): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('IT010', LineCategory::Obat, 1, '50000'),
            $this->line('IT010', LineCategory::Obat, 2, '50000'),
        ]);

        $finding = $this->runRule($claim, 'R02');

        $this->assertSame(3, $finding?->severity);
        $this->assertCount(2, $finding->evidence['claim_line_ids']);
        $this->assertSame(2, $finding->evidence['values'][0]['line_count']);
    }

    public function test_more_extra_lines_raise_severity_up_to_five(): void
    {
        $lines = array_fill(0, 5, $this->line('IT010', LineCategory::Obat, 1, '50000'));

        $this->assertSame(5, $this->runRule($this->importClaim(lines: $lines), 'R02')?->severity);
    }

    public function test_no_finding_when_date_or_price_differs(): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('IT010', LineCategory::Obat, 1, '50000', '2026-11-03 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 1, '50000', '2026-11-04 09:00:00'),
            $this->line('IT011', LineCategory::Obat, 1, '40000'),
            $this->line('IT011', LineCategory::Obat, 1, '41000'),
        ]);

        $this->assertNull($this->runRule($claim, 'R02'));
    }
}
