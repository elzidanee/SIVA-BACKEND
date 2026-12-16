<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Domain\Claims\ClaimAssessor;

/**
 * calc_priority (R0): recomputes score, lane, priority and suggested action from stored findings.
 */
final class CalcPriorityTool implements Tool
{
    public function __construct(private readonly ClaimAssessor $assessor) {}

    public function name(): string
    {
        return 'calc_priority';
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
            'required' => ['score', 'lane', 'priority_score', 'suggested_action'],
            'properties' => [
                'score' => ['type' => 'integer'],
                'lane' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
                'priority_score' => ['type' => 'string'],
                'suggested_action' => ['type' => 'string', 'enum' => ['release', 'hold']],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);

        $assessment = $this->assessor->recalculate($ctx->claim);

        return [
            'score' => $assessment->score,
            'lane' => $assessment->lane->value,
            'priority_score' => $assessment->priorityScore,
            'suggested_action' => $assessment->suggestedAction->value,
        ];
    }
}
