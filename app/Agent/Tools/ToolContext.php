<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Models\AgentRun;
use App\Models\Claim;
use InvalidArgumentException;

/**
 * What a tool may act on: the current run and its claim only.
 */
final readonly class ToolContext
{
    public function __construct(
        public AgentRun $run,
        public Claim $claim,
    ) {}

    /**
     * Tools receive `claim_id` from the planner; it must be the run's own claim.
     *
     * @param  array<string, mixed>  $input
     */
    public function assertOwnClaim(array $input): void
    {
        if ((int) ($input['claim_id'] ?? 0) !== $this->claim->id) {
            throw new InvalidArgumentException('claim_id tidak sesuai dengan klaim pada run ini.');
        }
    }
}
