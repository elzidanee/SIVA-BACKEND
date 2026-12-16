<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClaimLine;
use App\Models\Finding;
use App\Support\CanonicalJson;
use App\Support\IsoTime;

/**
 * evidence_hash = sha256(CanonicalJson({claim, lines, documents, findings})) for the claim's
 * current version (PRD 11.1). Reads fresh rows so it reflects what is stored right now.
 */
final class EvidenceHasher
{
    public function hash(Claim $claim): string
    {
        return CanonicalJson::hash($this->evidence($claim));
    }

    /**
     * @return array<string, mixed>
     */
    public function evidence(Claim $claim): array
    {
        $lines = ClaimLine::query()->where('claim_id', $claim->id)->orderBy('id')->get()
            ->map(fn (ClaimLine $line): array => [
                'id' => $line->id,
                'item_code' => $line->item_code,
                'category' => $line->category->value,
                'qty' => $line->qty,
                'unit_price' => $line->unit_price,
                'amount' => $line->amount,
                'performed_at' => IsoTime::format($line->performed_at),
            ])->all();

        $documents = ClaimDocument::query()->where('claim_id', $claim->id)->get()
            ->map(fn (ClaimDocument $document): array => [
                'type' => $document->type->value,
                'status' => $document->status->value,
            ])
            ->sortBy([['type', 'asc'], ['status', 'asc']])
            ->values()
            ->all();

        $findings = Finding::query()
            ->where('claim_id', $claim->id)
            ->where('claim_version', $claim->version)
            ->orderBy('rule_code')
            ->orderBy('id')
            ->get()
            ->map(fn (Finding $finding): array => [
                'rule_code' => $finding->rule_code,
                'severity' => $finding->severity,
                'evidence' => $finding->evidence,
            ])->all();

        return [
            'claim' => [
                'id' => $claim->id,
                'version' => $claim->version,
                'dx_code' => $claim->dx_code,
                'admission_date' => IsoTime::date($claim->admission_date),
                'discharge_date' => IsoTime::date($claim->discharge_date),
                'total_amount' => $claim->total_amount,
                'room_class' => $claim->room_class,
            ],
            'lines' => $lines,
            'documents' => $documents,
            'findings' => $findings,
        ];
    }
}
