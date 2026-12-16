<?php

declare(strict_types=1);

namespace App\Enums;

enum DecisionAction: string
{
    case Release = 'release';
    case Hold = 'hold';
    case Reject = 'reject';
}
