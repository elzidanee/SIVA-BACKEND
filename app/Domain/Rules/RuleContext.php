<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Claims\ClaimHistory;
use App\Domain\Reference\ReferenceRepository;
use App\Models\Claim;

/**
 * Read-only input for rules (PRD 9.1): the claim with its lines and documents, reference data,
 * claim history, and the parameters of the rule being evaluated.
 */
final class RuleContext
{
    /** @var array<string, array<string, mixed>> */
    private array $paramsByCode;

    /**
     * @param  array<string, array<string, mixed>>  $paramsByCode
     */
    public function __construct(
        public readonly Claim $claim,
        public readonly ReferenceRepository $reference,
        public readonly ClaimHistory $history,
        array $paramsByCode = [],
    ) {
        $claim->loadMissing(['lines', 'documents']);
        $this->paramsByCode = $paramsByCode;
    }

    /**
     * A rule parameter from `rules.params`, falling back to the given default.
     */
    public function param(string $ruleCode, string $key, mixed $default): mixed
    {
        return $this->paramsByCode[$ruleCode][$key] ?? $default;
    }
}
