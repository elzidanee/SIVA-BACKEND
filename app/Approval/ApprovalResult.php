<?php

declare(strict_types=1);

namespace App\Approval;

use App\Models\Claim;
use App\Models\Decision;
use App\Models\Proposal;

/**
 * The final state after an approval: the proposal, the decision when one was executed, and the claim.
 */
final readonly class ApprovalResult
{
    public function __construct(
        public Proposal $proposal,
        public ?Decision $decision,
        public ?Claim $claim,
    ) {}
}
