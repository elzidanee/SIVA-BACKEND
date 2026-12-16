<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\Rules\DateInconsistencyRule;
use App\Domain\Rules\Rules\DuplicateClaimRule;
use App\Domain\Rules\Rules\DuplicateItemRule;
use App\Domain\Rules\Rules\EpisodeSplitRule;
use App\Domain\Rules\Rules\IncompleteDocumentsRule;
use App\Domain\Rules\Rules\InvalidCodeRule;
use App\Domain\Rules\Rules\LengthOfStayRule;
use App\Domain\Rules\Rules\PeerTotalRule;
use App\Domain\Rules\Rules\ProcedureMismatchRule;
use App\Domain\Rules\Rules\QuickReadmissionRule;
use App\Domain\Rules\Rules\TariffAboveReferenceRule;
use App\Domain\Rules\Rules\UnindicatedItemRule;

/**
 * Rules implemented in code (R01–R12), keyed by code. A rule configured in a pack but not listed
 * here is skipped by the engine.
 */
final class RuleRegistry
{
    /** @var list<class-string<Rule>> */
    private const RULES = [
        DuplicateClaimRule::class,
        DuplicateItemRule::class,
        EpisodeSplitRule::class,
        TariffAboveReferenceRule::class,
        PeerTotalRule::class,
        LengthOfStayRule::class,
        ProcedureMismatchRule::class,
        UnindicatedItemRule::class,
        IncompleteDocumentsRule::class,
        DateInconsistencyRule::class,
        QuickReadmissionRule::class,
        InvalidCodeRule::class,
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
