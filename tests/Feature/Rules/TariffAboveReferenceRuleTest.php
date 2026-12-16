<?php

declare(strict_types=1);

namespace Tests\Feature\Rules;

use App\Domain\Rules\RuleEngine;
use App\Domain\Rules\RuleFinding;
use App\Enums\LineCategory;
use App\Models\Claim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class TariffAboveReferenceRuleTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        $this->tariff('IT010', 'K2', '80000.00', '100000.00');
        $this->tariff('IT011', 'K2', '40000.00', '50000.00');
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function bands(): array
    {
        return [
            'ratio 1.2 → 1' => ['120000', 1],
            'ratio 1.5 → 2' => ['150000', 2],
            'ratio 2.0 → 3' => ['200000', 3],
            'ratio 3.0 → 4' => ['300000', 4],
            'ratio 3.05 → 5' => ['305000', 5],
        ];
    }

    #[DataProvider('bands')]
    public function test_severity_follows_the_highest_ratio(string $unitPrice, int $severity): void
    {
        $this->assertSame($severity, $this->r04($this->claimWith($unitPrice, '50000'))?->severity);
    }

    public function test_evidence_lists_every_line_above_max_ref(): void
    {
        $claim = $this->claimWith('305000', '60000');
        $finding = $this->r04($claim);

        $lineIds = $claim->lines()->orderBy('id')->pluck('id')->all();

        $this->assertSame($lineIds, $finding?->evidence['claim_line_ids']);
        $this->assertSame('3.05', $finding->evidence['values'][0]['ratio']);
        $this->assertSame('1.20', $finding->evidence['values'][1]['ratio']);
        $this->assertSame('100000.00', $finding->evidence['refs'][0]['max_ref']);
    }

    public function test_no_finding_at_or_below_max_ref_or_without_tariff(): void
    {
        $this->assertNull($this->r04($this->claimWith('100000', '50000')));
        $this->assertNull($this->r04($this->claimWith('100000', '50000', roomClass: 'K3')));
    }

    private function claimWith(string $price10, string $price11, string $roomClass = 'K2'): Claim
    {
        return $this->importClaim(['room_class' => $roomClass], [
            ['item_code' => 'IT010', 'category' => LineCategory::Obat, 'description' => 'Obat A', 'qty' => 1, 'unit_price' => $price10],
            ['item_code' => 'IT011', 'category' => LineCategory::Obat, 'description' => 'Obat B', 'qty' => 2, 'unit_price' => $price11],
        ]);
    }

    private function r04(Claim $claim): ?RuleFinding
    {
        return app(RuleEngine::class)->runOnly($claim, ['R04'])[0]->finding ?? null;
    }
}
