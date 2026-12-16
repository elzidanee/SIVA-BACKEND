<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Valid reasons for a human decision (PRD 14.1).
 */
enum ReasonCode: string
{
    case NeedsAudit = 'NEEDS_AUDIT';
    case IncompleteDocs = 'INCOMPLETE_DOCS';
    case PriceMismatch = 'PRICE_MISMATCH';
    case Duplicate = 'DUPLICATE';
    case CodingError = 'CODING_ERROR';
    case Other = 'OTHER';
}
