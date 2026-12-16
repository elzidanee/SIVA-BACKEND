<?php

declare(strict_types=1);

namespace App\Agent\Planner;

/**
 * The planner's choice: {"tool": "...", "args": {...}, "reason": "..."} (PRD 10.4).
 */
final readonly class PlannedStep
{
    /**
     * @param  array<string, mixed>  $args
     */
    public function __construct(
        public string $tool,
        public array $args,
        public string $reason,
    ) {}
}
