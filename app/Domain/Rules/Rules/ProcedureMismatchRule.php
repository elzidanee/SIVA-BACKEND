<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Enums\LineCategory;
use App\Models\ClaimLine;

/**
 * R07 Tindakan tidak cocok diagnosis: `tindakan` lines whose (diagnosis, procedure) pair is not in
 * ref_dx_procedure. Severity `min(5, 2 + mismatches − 1)`. Unknown diagnosis or procedure codes
 * are left to R12.
 */
final class ProcedureMismatchRule implements Rule
{
    public function code(): string
    {
        return 'R07';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;

        if ($ctx->reference->diagnosis($claim->dx_code) === null) {
            return null;
        }

        $allowed = $ctx->reference->allowedProcedures($claim->dx_code);
        $mismatched = $claim->lines
            ->sortBy('id')
            ->filter(fn (ClaimLine $line): bool => $line->category === LineCategory::Tindakan
                && $ctx->reference->procedureExists($line->item_code)
                && ! in_array($line->item_code, $allowed, true))
            ->values();

        if ($mismatched->isEmpty()) {
            return null;
        }

        $codes = $mismatched->pluck('item_code')->unique()->values()->all();

        return RuleFinding::make(
            'R07',
            min(5, 2 + $mismatched->count() - 1),
            'Tindakan '.implode(', ', $codes)." tidak lazim untuk diagnosis {$claim->dx_code} menurut tabel referensi. Perlu ditinjau.",
            $mismatched->pluck('id')->all(),
            [['dx_code' => $claim->dx_code, 'allowed_procedures' => $allowed]],
            ['procedure_codes' => $codes, 'mismatch_count' => $mismatched->count()],
        );
    }
}
