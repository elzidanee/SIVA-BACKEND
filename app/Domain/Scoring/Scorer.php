<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

/**
 * claims.score = min(100, Σ finding.score) over the current version's findings (PRD 9.3).
 */
final class Scorer
{
    /**
     * @param  iterable<FindingSummary>  $findings
     */
    public function score(iterable $findings): int
    {
        $total = 0;

        foreach ($findings as $finding) {
            $total += $finding->score;
        }

        return min(100, $total);
    }
}
