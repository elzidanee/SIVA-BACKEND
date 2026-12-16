<?php

declare(strict_types=1);

namespace App\Enums;

enum ProposalKind: string
{
    case Clarification = 'clarification';
    case Decision = 'decision';
    case BatchRelease = 'batch_release';
}
