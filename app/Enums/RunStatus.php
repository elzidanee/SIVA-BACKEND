<?php

declare(strict_types=1);

namespace App\Enums;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case WaitingApproval = 'waiting_approval';
    case WaitingClarification = 'waiting_clarification';
    case Completed = 'completed';
    case Failed = 'failed';
    case BudgetExhausted = 'budget_exhausted';
}
