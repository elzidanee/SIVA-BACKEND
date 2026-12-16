<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Tools\Contracts\Tool;
use App\Domain\Rules\RuleEngine;

/**
 * detect_duplicate_episode (R0): other claims of the member that look like duplicates (R01), split
 * episodes (R03) or quick readmissions (R11). Read-only: no finding is stored.
 */
final class DetectDuplicateEpisodeTool implements Tool
{
    private const SECTIONS = ['R01' => 'duplicates', 'R03' => 'episode_pairs', 'R11' => 'readmissions'];

    public function __construct(private readonly RuleEngine $engine) {}

    public function name(): string
    {
        return 'detect_duplicate_episode';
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
        $list = ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['claim_no']]];

        return [
            'type' => 'object',
            'required' => array_values(self::SECTIONS),
            'properties' => array_fill_keys(array_values(self::SECTIONS), $list),
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);
        $output = array_fill_keys(array_values(self::SECTIONS), []);

        foreach ($this->engine->runOnly($ctx->claim->refresh(), array_keys(self::SECTIONS)) as $result) {
            $output[self::SECTIONS[$result->finding->ruleCode]] = array_values($result->finding->evidence['values']);
        }

        return $output;
    }
}
