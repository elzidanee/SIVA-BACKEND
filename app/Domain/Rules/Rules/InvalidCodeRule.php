<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Enums\LineCategory;

/**
 * R12 Kode tidak valid: the diagnosis is not in ref_diagnoses (4), a `tindakan` line is not in
 * ref_procedures (3), or another line is not in ref_items (2). The highest severity is taken.
 */
final class InvalidCodeRule implements Rule
{
    public function code(): string
    {
        return 'R12';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $severity = 0;
        $lineIds = [];
        $invalid = [];

        if ($ctx->reference->diagnosis($claim->dx_code) === null) {
            $severity = 4;
            $invalid[] = ['field' => 'dx_code', 'code' => $claim->dx_code];
        }

        foreach ($claim->lines->sortBy('id') as $line) {
            $isProcedure = $line->category === LineCategory::Tindakan;
            $known = $isProcedure
                ? $ctx->reference->procedureExists($line->item_code)
                : $ctx->reference->itemExists($line->item_code);

            if ($known) {
                continue;
            }

            $severity = max($severity, $isProcedure ? 3 : 2);
            $lineIds[] = $line->id;
            $invalid[] = ['field' => $isProcedure ? 'procedure_code' : 'item_code', 'code' => $line->item_code, 'claim_line_id' => $line->id];
        }

        if ($invalid === []) {
            return null;
        }

        return RuleFinding::make(
            'R12',
            $severity,
            'Kode tidak ditemukan di tabel referensi: '.implode(', ', array_column($invalid, 'code')).'. Perlu ditinjau.',
            $lineIds,
            values: ['invalid_codes' => $invalid],
        );
    }
}
