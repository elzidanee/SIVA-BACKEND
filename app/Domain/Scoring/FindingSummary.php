<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

/**
 * The parts of a finding that scoring needs.
 */
final readonly class FindingSummary
{
    public function __construct(
        public string $ruleCode,
        public int $severity,
        public int $score,
    ) {}
}
