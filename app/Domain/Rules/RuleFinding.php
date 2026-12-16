<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use InvalidArgumentException;

/**
 * The result of one rule on one claim (PRD 9.1). Named RuleFinding to keep it apart from
 * the Eloquent model App\Models\Finding. The explanation comes from a code template, never an LLM.
 */
final readonly class RuleFinding
{
    /**
     * @param  array{claim_line_ids: list<int>, refs: list<array<string, mixed>>, values: array<mixed>}  $evidence
     */
    public function __construct(
        public string $ruleCode,
        public int $severity,
        public array $evidence,
        public string $explanation,
    ) {
        if ($severity < 1 || $severity > 5) {
            throw new InvalidArgumentException("Severity harus 1..5, diberikan {$severity}.");
        }
    }

    /**
     * @param  list<int>  $claimLineIds
     * @param  list<array<string, mixed>>  $refs
     * @param  array<mixed>  $values
     */
    public static function make(string $ruleCode, int $severity, string $explanation, array $claimLineIds = [], array $refs = [], array $values = []): self
    {
        return new self($ruleCode, $severity, [
            'claim_line_ids' => $claimLineIds,
            'refs' => $refs,
            'values' => $values,
        ], $explanation);
    }
}
