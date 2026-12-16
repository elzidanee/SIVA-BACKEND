<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClaimLine;
use App\Models\Finding;

/**
 * get_claim_bundle (R0): the claim with its lines, documents (type and status, no text), the five
 * latest other claims of the member, and current findings. Only the member's pseudo_id is exposed.
 */
final class GetClaimBundleTool implements Tool
{
    private const HISTORY_LIMIT = 5;

    public function name(): string
    {
        return 'get_claim_bundle';
    }

    public function risk(): string
    {
        return 'R0';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['claim_id'],
            'additionalProperties' => false,
            'properties' => ['claim_id' => ['type' => 'integer', 'minimum' => 1]],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['claim', 'lines', 'documents', 'member_history', 'findings'],
            'properties' => [
                'claim' => ['type' => 'object', 'required' => ['id', 'claim_no', 'member_pseudo_id', 'dx_code', 'total_amount', 'version']],
                'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'item_code', 'category', 'qty', 'unit_price', 'amount']]],
                'documents' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'type', 'status']]],
                'member_history' => ['type' => 'array', 'maxItems' => self::HISTORY_LIMIT, 'items' => ['type' => 'object']],
                'findings' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'rule_code', 'severity', 'score']]],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);
        $claim = $ctx->claim->refresh()->load(['lines', 'documents', 'member']);

        return [
            'claim' => [
                'id' => $claim->id,
                'claim_no' => $claim->claim_no,
                'member_pseudo_id' => $claim->member->pseudo_id,
                'dx_code' => $claim->dx_code,
                'room_class' => $claim->room_class,
                'admission_date' => $claim->admission_date->toDateString(),
                'discharge_date' => $claim->discharge_date->toDateString(),
                'total_amount' => $claim->total_amount,
                'status' => $claim->status->value,
                'version' => $claim->version,
            ],
            'lines' => $claim->lines->sortBy('id')->values()->map(fn (ClaimLine $line): array => [
                'id' => $line->id,
                'item_code' => $line->item_code,
                'category' => $line->category->value,
                'qty' => $line->qty,
                'unit_price' => $line->unit_price,
                'amount' => $line->amount,
                'performed_date' => $line->performed_at?->toDateString(),
            ])->all(),
            'documents' => $claim->documents->sortBy('id')->values()->map(fn (ClaimDocument $document): array => [
                'id' => $document->id,
                'type' => $document->type->value,
                'status' => $document->status->value,
            ])->all(),
            'member_history' => Claim::query()
                ->where('member_id', $claim->member_id)
                ->whereKeyNot($claim->id)
                ->orderByDesc('admission_date')
                ->orderByDesc('id')
                ->limit(self::HISTORY_LIMIT)
                ->get()
                ->map(fn (Claim $other): array => [
                    'claim_no' => $other->claim_no,
                    'dx_code' => $other->dx_code,
                    'admission_date' => $other->admission_date->toDateString(),
                    'discharge_date' => $other->discharge_date->toDateString(),
                    'total_amount' => $other->total_amount,
                ])->all(),
            'findings' => $claim->currentFindings()->orderBy('rule_code')->orderBy('id')->get()
                ->map(fn (Finding $finding): array => [
                    'id' => $finding->id,
                    'rule_code' => $finding->rule_code,
                    'severity' => $finding->severity,
                    'score' => $finding->score,
                ])->all(),
        ];
    }
}
