<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Domain\Rules\SeverityBands;
use App\Enums\LineCategory;
use App\Models\ClaimLine;
use App\Support\Money;

/**
 * R08 Item tanpa indikasi: `obat`/`penunjang` lines whose (diagnosis, item) pair is not in
 * ref_dx_item. Severity by the share of flagged value in the total: <0.05→1, <0.15→2, <0.30→3,
 * <0.50→4, else 5. Unknown diagnosis or item codes are left to R12.
 */
final class UnindicatedItemRule implements Rule
{
    /** @var list<array{0: string, 1: int}> */
    private const DEFAULT_BANDS = [['0.05', 1], ['0.15', 2], ['0.30', 3], ['0.50', 4]];

    public function code(): string
    {
        return 'R08';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;

        if ($ctx->reference->diagnosis($claim->dx_code) === null || Money::compare($claim->total_amount, '0') <= 0) {
            return null;
        }

        $indicated = $ctx->reference->indicatedItems($claim->dx_code);
        $flagged = $claim->lines
            ->sortBy('id')
            ->filter(fn (ClaimLine $line): bool => in_array($line->category, [LineCategory::Obat, LineCategory::Penunjang], true)
                && $ctx->reference->itemExists($line->item_code)
                && ! in_array($line->item_code, $indicated, true))
            ->values();

        if ($flagged->isEmpty()) {
            return null;
        }

        $flaggedAmount = Money::add(...$flagged->pluck('amount')->all());
        $share = Money::ratio($flaggedAmount, $claim->total_amount);
        $sharePercent = bcmul($share, '100', 2);
        $codes = $flagged->pluck('item_code')->unique()->values()->all();

        return RuleFinding::make(
            'R08',
            SeverityBands::below($share, $ctx->param('R08', 'severity_bands', self::DEFAULT_BANDS), 5),
            'Item '.implode(', ', $codes)." tidak memiliki indikasi untuk diagnosis {$claim->dx_code} menurut tabel referensi, senilai {$sharePercent}% dari total klaim. Perlu ditinjau.",
            $flagged->pluck('id')->all(),
            [['dx_code' => $claim->dx_code]],
            ['item_codes' => $codes, 'flagged_amount' => $flaggedAmount, 'total_amount' => $claim->total_amount, 'share_pct' => $sharePercent],
        );
    }
}
