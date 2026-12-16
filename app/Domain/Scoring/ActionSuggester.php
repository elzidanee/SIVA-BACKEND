<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

use App\Enums\DecisionAction;

/**
 * The agent's suggested action, computed by code (PRD 9.3): hold when score ≥ 20 or a required
 * document is missing, otherwise release. Never reject.
 */
final class ActionSuggester
{
    public function suggest(int $score, bool $hasMissingRequiredDocuments): DecisionAction
    {
        if ($score >= (int) config('siva.scoring.hold_min_score') || $hasMissingRequiredDocuments) {
            return DecisionAction::Hold;
        }

        return DecisionAction::Release;
    }
}
