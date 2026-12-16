<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Memo\TemplateMemoWriter;
use App\Agent\Tools\Contracts\Tool;
use App\Domain\Claims\ClaimAssessor;
use App\Models\Finding;
use App\Models\Memo;

/**
 * draft_review_memo (R0): writes a review memo for the claim's current version. In M1 the memo
 * comes from the deterministic template; the LLM memo and MemoValidator follow in M2.
 */
final class DraftReviewMemoTool implements Tool
{
    public function __construct(
        private readonly ClaimAssessor $assessor,
        private readonly TemplateMemoWriter $writer,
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

        $memo = Memo::query()->create([
            'claim_id' => $claim->id,
            'run_id' => $ctx->run->id,
            'claim_version' => $claim->version,
            'body_md' => $this->writer->write($claim, $findings, $assessment->suggestedAction),
            'validated' => true,
        ]);

        return ['memo_id' => $memo->id, 'validated' => true, 'source' => 'template'];
    }
}
