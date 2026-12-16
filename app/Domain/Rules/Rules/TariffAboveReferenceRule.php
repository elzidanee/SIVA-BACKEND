<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Support\Money;

/**
 * R04 Tarif di atas referensi: a line whose unit price exceeds `max_ref` of its tariff for the
 * claim's room class. Severity by the highest ratio: ≤1.2→1, ≤1.5→2, ≤2→3, ≤3→4, >3→5.
 */
final class TariffAboveReferenceRule implements Rule
{
    /** @var list<array{0: string, 1: int}> */
    private const DEFAULT_BANDS = [['1.2', 1], ['1.5', 2], ['2', 3], ['3', 4]];

    public function code(): string
    {
        return 'R04';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $flaggedLineIds = [];
        $refs = [];
        $values = [];
        $highestRatio = '0';

        foreach ($claim->lines->sortBy('id') as $line) {
            $tariff = $ctx->reference->tariff($line->item_code, $claim->room_class);

            if ($tariff === null || Money::compare($tariff->max_ref, '0') <= 0) {
                continue;
            }

            if (Money::compare($line->unit_price, $tariff->max_ref) <= 0) {
                continue;
            }

            $ratio = Money::ratio($line->unit_price, $tariff->max_ref);
            $highestRatio = bccomp($ratio, $highestRatio, 4) > 0 ? $ratio : $highestRatio;

            $flaggedLineIds[] = $line->id;
            $refs[] = [
                'item_code' => $line->item_code,
                'room_class' => $claim->room_class,
                'median' => $tariff->median,
                'max_ref' => $tariff->max_ref,
            ];
            $values[] = [
                'claim_line_id' => $line->id,
                'item_code' => $line->item_code,
                'unit_price' => $line->unit_price,
                'max_ref' => $tariff->max_ref,
                'ratio' => bcadd($ratio, '0', 2),
            ];
        }

        if ($flaggedLineIds === []) {
            return null;
        }

        /** @var list<array{0: string, 1: int}> $bands */
        $bands = $ctx->param('R04', 'severity_bands', self::DEFAULT_BANDS);
        $count = count($flaggedLineIds);
        $displayRatio = bcadd($highestRatio, '0', 2);

        return RuleFinding::make(
            'R04',
            $this->severityFor($highestRatio, $bands),
            "Harga satuan pada {$count} baris melebihi tarif referensi maksimum kelas {$claim->room_class}, dengan rasio tertinggi {$displayRatio}×. Perlu ditinjau.",
            $flaggedLineIds,
            $refs,
            $values,
        );
    }

    /**
     * @param  list<array{0: string, 1: int}>  $bands
     */
    private function severityFor(string $ratio, array $bands): int
    {
        foreach ($bands as [$upperBound, $severity]) {
            if (bccomp($ratio, (string) $upperBound, 4) <= 0) {
                return (int) $severity;
            }
        }

        return 5;
    }
}
