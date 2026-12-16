<?php

declare(strict_types=1);

namespace App\Enums;

enum ClarificationStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Sent = 'sent';
    case Answered = 'answered';
    case Expired = 'expired';
}
