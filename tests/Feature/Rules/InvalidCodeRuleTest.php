<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Enums\LineCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class InvalidCodeRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_unknown_diagnosis_is_severity_four(): void
    {
        $finding = $this->runRule($this->importClaim(['dx_code' => 'DX999']), 'R12');

        $this->assertSame(4, $finding?->severity);
        $this->assertSame([['field' => 'dx_code', 'code' => 'DX999']], $finding->evidence['values']['invalid_codes']);
    }

    public function test_unknown_procedure_is_severity_three_and_unknown_item_two(): void
    {
        $this->assertSame(3, $this->runRule($this->importClaim(lines: [
            $this->line('PR999', LineCategory::Tindakan, 1, '500000'),
            $this->line('IT099', LineCategory::Obat, 1, '50000'),
        ]), 'R12')?->severity);

        $this->assertSame(2, $this->runRule($this->importClaim(lines: [$this->line('IT099', LineCategory::Obat, 1, '50000')]), 'R12')?->severity);
    }

    public function test_no_finding_when_every_code_is_known(): void
    {
        $this->assertNull($this->runRule($this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('PR001', LineCategory::Tindakan, 1, '500000'),
            $this->line('IT045', LineCategory::Penunjang, 1, '100000'),
        ]), 'R12'));
    }
}
