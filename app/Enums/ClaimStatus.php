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
}
