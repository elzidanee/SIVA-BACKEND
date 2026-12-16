<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Claims\LengthOfStay;
use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Domain\Rules\SeverityBands;

/**
 * R06 Lama rawat janggal: length of stay above `los_max` or below `los_min` of the diagnosis.
 * Above: `(los − max) / max(max, 1)` ≤0.5→2, ≤1→3, ≤2→4, >2→5. Below the minimum: 2.
 * Skipped when the diagnosis is not in the reference (R12) or discharge precedes admission (R10).
 */
final class LengthOfStayRule implements Rule
{
    /** @var list<array{0: string, 1: int}> */
    private const DEFAULT_BANDS = [['0.5', 2], ['1', 3], ['2', 4]];

    public function code(): string
    {
        return 'R06';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $diagnosis = $ctx->reference->diagnosis($claim->dx_code);

        if ($diagnosis === null || $claim->discharge_date->lt($claim->admission_date)) {
            return null;
        }

        $los = LengthOfStay::days($claim);
        $values = ['los' => $los, 'los_min' => $diagnosis->los_min, 'los_max' => $diagnosis->los_max];
        $refs = [['dx_code' => $diagnosis->code, 'los_min' => $diagnosis->los_min, 'los_max' => $diagnosis->los_max]];

        if ($los > $diagnosis->los_max) {
            $excess = bcdiv((string) ($los - $diagnosis->los_max), (string) max($diagnosis->los_max, 1), 4);

            return RuleFinding::make(
                'R06',
                SeverityBands::atMost($excess, $ctx->param('R06', 'severity_bands', self::DEFAULT_BANDS), 5),
                "Lama rawat {$los} hari melebihi rentang wajar {$diagnosis->los_min}–{$diagnosis->los_max} hari untuk diagnosis {$diagnosis->code}. Perlu ditinjau.",
                refs: $refs,
                values: [...$values, 'excess_ratio' => bcadd($excess, '0', 2)],
            );
        }

        if ($los < $diagnosis->los_min) {
            return RuleFinding::make(
                'R06',
                (int) $ctx->param('R06', 'severity_below_min', 2),
                "Lama rawat {$los} hari di bawah rentang wajar {$diagnosis->los_min}–{$diagnosis->los_max} hari untuk diagnosis {$diagnosis->code}. Perlu ditinjau.",
                refs: $refs,
                values: $values,
            );
        }

        return null;
    }
}
