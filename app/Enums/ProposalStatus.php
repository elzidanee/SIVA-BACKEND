<?php

declare(strict_types=1);

namespace App\Enums;

enum ProposalStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Executed = 'executed';
    case Expired = 'expired';
    case Superseded = 'superseded';
    case Declined = 'declined';
}
