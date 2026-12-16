<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\Rules\DuplicateClaimRule;
use App\Domain\Rules\Rules\IncompleteDocumentsRule;
use App\Domain\Rules\Rules\TariffAboveReferenceRule;

/**
 * Rules implemented in code, keyed by code. A rule configured in a pack but not listed here
 * is skipped by the engine until it is implemented.
 */
final class RuleRegistry
{
    /** @var list<class-string<Rule>> */
    private const RULES = [
        DuplicateClaimRule::class,
        TariffAboveReferenceRule::class,
        IncompleteDocumentsRule::class,
    ];

    /** @var array<string, Rule>|null */
    private ?array $rules = null;

    /**
     * @return array<string, Rule>
     */
    public function all(): array
    {
        if ($this->rules === null) {
            $this->rules = [];

            foreach (self::RULES as $class) {
                $rule = new $class;
                $this->rules[$rule->code()] = $rule;
            }

            ksort($this->rules);
        }

        return $this->rules;
    }

    public function has(string $code): bool
    {
        return array_key_exists($code, $this->all());
    }
}
