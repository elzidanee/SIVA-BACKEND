<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimLine;

/**
 * Compares facts read from a document with the claim (PRD 10.3, extract_from_document). The claim
 * is never changed; differences are only reported. Fields the document does not state are skipped.
 */
final class DocumentDiscrepancies
{
    /**
     * @param  array{admission_date: string|null, discharge_date: string|null, diagnosis_code: string|null, procedures: list<string>}  $facts
     * @return list<array{field: string, claim_value: string, document_value: string}>
     */
    public static function between(Claim $claim, array $facts): array
    {
        $discrepancies = [];
        $compare = [
            'admission_date' => $claim->admission_date->toDateString(),
            'discharge_date' => $claim->discharge_date->toDateString(),
            'diagnosis_code' => $claim->dx_code,
        ];

        foreach ($compare as $field => $claimValue) {
            if ($facts[$field] !== null && $facts[$field] !== $claimValue) {
                $discrepancies[] = ['field' => $field, 'claim_value' => $claimValue, 'document_value' => $facts[$field]];
            }
        }

        if ($facts['procedures'] !== []) {
            $claimed = $claim->lines
                ->filter(fn (ClaimLine $line): bool => $line->category === LineCategory::Tindakan)
                ->pluck('item_code')->unique()->sort()->values()->all();
            $documented = array_values(array_unique($facts['procedures']));
            sort($documented);

            if ($claimed !== $documented) {
                $discrepancies[] = ['field' => 'procedures', 'claim_value' => implode(', ', $claimed), 'document_value' => implode(', ', $documented)];
            }
        }

        return $discrepancies;
    }
}
