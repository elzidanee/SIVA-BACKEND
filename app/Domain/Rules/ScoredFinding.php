<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/**
 * A rule finding with its weight and score: round(weight × severity / 5) (PRD 9.2).
 */
final readonly class ScoredFinding
{
    public function __construct(
        public RuleFinding $finding,
        public int $weight,
        public int $score,
    ) {}

    public static function fromWeight(RuleFinding $finding, int $weight): self
    {
        // Integer half-up rounding of weight × severity / 5, without floats.
        $score = intdiv($weight * $finding->severity * 2 + 5, 10);

        return new self($finding, $weight, $score);
    }
}
