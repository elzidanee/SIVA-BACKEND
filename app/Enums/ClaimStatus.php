<?php

declare(strict_types=1);

namespace App\Enums;

enum ClaimStatus: string
{
    case Imported = 'imported';
    case Triaged = 'triaged';
    case Cleared = 'cleared';
    case Investigating = 'investigating';
    case WaitingApproval = 'waiting_approval';
    case WaitingClarification = 'waiting_clarification';
    case ReadyForReview = 'ready_for_review';
    case Released = 'released';
    case Held = 'held';
    case Rejected = 'rejected';

    /**
     * Allowed transitions (PRD Bagian 13). Anything else is an invalid transition.
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Imported => [self::Cleared, self::Investigating],
            self::Cleared => [self::Investigating, self::Released, self::Held],
            self::Investigating => [self::WaitingApproval, self::ReadyForReview],
            self::WaitingApproval => [self::WaitingClarification, self::Investigating],
            self::WaitingClarification => [self::Investigating],
            self::ReadyForReview => [self::Released, self::Held, self::Rejected],
            self::Triaged, self::Released, self::Held, self::Rejected => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Released, self::Held, self::Rejected], true);
    }

    public static function fromDecision(DecisionAction $action): self
    {
        return match ($action) {
            DecisionAction::Release => self::Released,
            DecisionAction::Hold => self::Held,
            DecisionAction::Reject => self::Rejected,
        };
    }
}
