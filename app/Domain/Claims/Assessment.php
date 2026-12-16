<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Enums\DecisionAction;
use App\Enums\Lane;

/**
 * The computed state of a claim version: score, lane, priority and suggested action (PRD 9.3).
 */
final readonly class Assessment
{
    /**
     * @param  list<int>  $findingIds
     */
    public function __construct(
        public int $score,
        public Lane $lane,
        public string $priorityScore,
        public bool $sampled,
        public DecisionAction $suggestedAction,
        public string $evidenceHash,
        public array $findingIds,
    ) {}
}
