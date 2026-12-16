<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Models\ClaimLine;

/**
 * R10 Tanggal tidak konsisten: discharge before admission (severity 5), or a line performed outside
 * [admission date, discharge date + 1 day] (severity 4).
 */
final class DateInconsistencyRule implements Rule
{
    public function code(): string
    {
        return 'R10';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $admission = $claim->admission_date->toDateString();
        $lastAllowed = $claim->discharge_date->addDay()->toDateString();
        $dischargeBeforeAdmission = $claim->discharge_date->lt($claim->admission_date);

        $outside = $claim->lines
            ->sortBy('id')
            ->filter(function (ClaimLine $line) use ($admission, $lastAllowed): bool {
                $date = $line->performed_at?->toDateString();

                return $date !== null && ($date < $admission || $date > $lastAllowed);
            })
            ->values();

        if (! $dischargeBeforeAdmission && $outside->isEmpty()) {
            return null;
        }

        $values = [
            'admission_date' => $admission,
            'discharge_date' => $claim->discharge_date->toDateString(),
            'lines_outside_stay' => $outside->map(fn (ClaimLine $line): array => [
                'claim_line_id' => $line->id,
                'item_code' => $line->item_code,
                'performed_date' => $line->performed_at->toDateString(),
            ])->all(),
        ];

        $explanation = $dischargeBeforeAdmission
            ? "Tanggal keluar {$values['discharge_date']} lebih awal dari tanggal masuk {$admission}."
            : "{$outside->count()} baris dilakukan di luar masa rawat {$admission} s.d. {$values['discharge_date']} (toleransi 1 hari).";

        return RuleFinding::make(
            'R10',
            $dischargeBeforeAdmission ? 5 : 4,
            $explanation.' Perlu ditinjau.',
            $outside->pluck('id')->all(),
            values: $values,
        );
    }
}
