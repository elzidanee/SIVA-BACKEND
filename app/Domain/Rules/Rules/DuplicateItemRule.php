<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Models\ClaimLine;

/**
 * R02 Item ganda: two or more lines of one claim with the same item code, performance date and
 * unit price. Severity `min(5, 2 + extra lines)`.
 */
final class DuplicateItemRule implements Rule
{
    public function code(): string
    {
        return 'R02';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $groups = $ctx->claim->lines
            ->sortBy('id')
            ->groupBy(fn (ClaimLine $line): string => implode('|', [
                $line->item_code,
                $line->performed_at?->toDateString() ?? '-',
                $line->unit_price,
            ]))
            ->filter(fn ($lines): bool => $lines->count() >= 2);

        if ($groups->isEmpty()) {
            return null;
        }

        $lineIds = [];
        $values = [];
        $extra = 0;

        foreach ($groups as $lines) {
            $first = $lines->first();
            $extra += $lines->count() - 1;
            array_push($lineIds, ...$lines->pluck('id')->all());
            $values[] = [
                'item_code' => $first->item_code,
                'performed_date' => $first->performed_at?->toDateString(),
                'unit_price' => $first->unit_price,
                'line_count' => $lines->count(),
            ];
        }

        sort($lineIds);
        $codes = implode(', ', array_unique(array_column($values, 'item_code')));

        return RuleFinding::make(
            'R02',
            min(5, 2 + $extra),
            "Item {$codes} ditagihkan lebih dari sekali pada tanggal dan harga satuan yang sama ({$extra} baris tambahan). Perlu ditinjau.",
            $lineIds,
            values: $values,
        );
    }
}
