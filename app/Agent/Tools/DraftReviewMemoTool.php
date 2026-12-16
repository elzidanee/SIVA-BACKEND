<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Memo\MemoComposer;
use App\Agent\Tools\Contracts\Tool;
use App\Domain\Claims\ClaimAssessor;
use App\Models\Finding;
use App\Models\Memo;

/**
 * draft_review_memo (R0): writes a review memo for the claim's current version: an LLM draft that
 * passed the MemoValidator, or the deterministic template (PRD 10.8). Either way `validated` is true.
 */
final class DraftReviewMemoTool implements Tool
{
    public function __construct(
        private readonly ClaimAssessor $assessor,
        private readonly MemoComposer $composer,
    ) {}

    public function name(): string
    {
        return 'draft_review_memo';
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
            'required' => ['memo_id', 'validated', 'source'],
            'properties' => [
                'memo_id' => ['type' => 'integer'],
                'validated' => ['type' => 'boolean'],
                'source' => ['type' => 'string', 'enum' => ['template', 'llm']],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);

        $assessment = $this->assessor->recalculate($ctx->claim);
        $claim = $ctx->claim->refresh();
        $findings = Finding::query()->whereKey($assessment->findingIds)->orderBy('rule_code')->orderBy('id')->get();

        $memo = $this->composer->compose($claim, $findings, $assessment->suggestedAction, $ctx->run);

        $stored = Memo::query()->create([
            'claim_id' => $claim->id,
            'run_id' => $ctx->run->id,
            'claim_version' => $claim->version,
            'body_md' => $memo['body_md'],
            'validated' => true,
        ]);

        return ['memo_id' => $stored->id, 'validated' => true, 'source' => $memo['source']];
    }
}
