<?php

declare(strict_types=1);

namespace App\Domain\Rules\Contracts;

use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;

/**
 * A deterministic, pure rule (PRD 9.1): no database writes, no LLM, no system clock.
 */
interface Rule
{
    /**
     * The rule code, 'R01'..'R12'.
     */
    public function code(): string;

    /**
     * Returns null when the claim shows no indication for this rule.
     */
    public function evaluate(RuleContext $ctx): ?RuleFinding;
}
