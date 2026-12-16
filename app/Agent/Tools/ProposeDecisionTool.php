<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Approval\ProposalService;
use App\Models\Memo;
use RuntimeException;

/**
 * propose_decision (R2): creates a decision proposal for human approval. Nothing else happens until
 * a person approves it; the suggested action is computed by code and is never `reject`.
 */
final class ProposeDecisionTool implements Tool
{
    public function __construct(private readonly ProposalService $proposals) {}

    public function name(): string
    {
        return 'propose_decision';
    }

    public function risk(): string
    {
        return 'R2';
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
            'required' => ['proposal_id'],
            'properties' => ['proposal_id' => ['type' => 'integer']],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);

        $claim = $ctx->claim->refresh();
        $memo = Memo::query()
            ->where('claim_id', $claim->id)
            ->where('run_id', $ctx->run->id)
            ->where('claim_version', $claim->version)
            ->latest('id')
            ->first();

        if ($memo === null) {
            throw new RuntimeException('Memo untuk versi klaim ini belum ada; jalankan draft_review_memo dulu.');
        }

        $proposal = $this->proposals->proposeDecision($claim, $memo->id, 'agent', $ctx->run->id);

        return ['proposal_id' => $proposal->id];
    }
}
