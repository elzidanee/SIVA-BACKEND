<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Enums\ClaimStatus;
use App\Enums\DocStatus;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClaimLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Imports a claim with its lines and creates its required documents with status `required`
 * (PRD 9.2). The total amount is the exact sum of the line amounts.
 */
final class ClaimImporter
{
    /**
     * @param  array{claim_no: string, member_id: int, provider_id: int, admission_date: string, discharge_date: string, dx_code: string, room_class: string, created_at?: \DateTimeInterface|string}  $claimData
     * @param  list<array{item_code: string, category: LineCategory|string, description: string, qty: int, unit_price: string, performed_at?: \DateTimeInterface|string|null}>  $lines
     */
    public function import(array $claimData, array $lines): Claim
    {
        return DB::transaction(function () use ($claimData, $lines): Claim {
            $amounts = array_map(
                fn (array $line): string => Money::multiply(Money::normalize($line['unit_price']), $line['qty']),
                $lines,
            );

            $claim = new Claim([
                ...$claimData,
                'total_amount' => Money::add(...$amounts),
                'status' => ClaimStatus::Imported,
                'version' => 1,
            ]);

            if (isset($claimData['created_at'])) {
                $claim->created_at = $claimData['created_at'];
            }

            $claim->save();

            foreach ($lines as $index => $line) {
                ClaimLine::query()->create([
                    ...$line,
                    'claim_id' => $claim->id,
                    'unit_price' => Money::normalize($line['unit_price']),
                    'amount' => $amounts[$index],
                ]);
            }

            foreach (RequiredDocuments::forLines($lines) as $type) {
                ClaimDocument::query()->create([
                    'claim_id' => $claim->id,
                    'type' => $type,
                    'status' => DocStatus::Required,
                ]);
            }

            return $claim->refresh();
        });
    }
}
