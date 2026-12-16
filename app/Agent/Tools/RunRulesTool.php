<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Domain\Claims\ClaimAssessor;
use App\Models\Finding;

/**
 * run_rules (R0): runs all rules, or the given codes, and stores findings for the current version.
 */
final class RunRulesTool implements Tool
{
    public function __construct(private readonly ClaimAssessor $assessor) {}

    public function name(): string
    {
        return 'run_rules';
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
            'properties' => [
                'claim_id' => ['type' => 'integer', 'minimum' => 1],
                'codes' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string', 'pattern' => '^R(0[1-9]|1[0-2])$']],
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['findings', 'score', 'lane'],
            'properties' => [
                'findings' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'required' => ['id', 'rule_code', 'severity', 'score'],
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'rule_code' => ['type' => 'string'],
                        'severity' => ['type' => 'integer'],
                        'score' => ['type' => 'integer'],
                    ],
                ]],
                'score' => ['type' => 'integer'],
                'lane' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);

        $assessment = $this->assessor->assess($ctx->claim, $ctx->run->id, $input['codes'] ?? null);

        $findings = Finding::query()->whereKey($assessment->findingIds)->orderBy('rule_code')->orderBy('id')->get()
            ->map(fn (Finding $finding): array => [
                'id' => $finding->id,
                'rule_code' => $finding->rule_code,
                'severity' => $finding->severity,
                'score' => $finding->score,
            ])->all();

        return ['findings' => $findings, 'score' => $assessment->score, 'lane' => $assessment->lane->value];
    }
}
