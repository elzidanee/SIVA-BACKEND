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
        public int $approvals = 1,
        public int $requiredApprovals = 1,
        /** @var list<Decision> one per claim of an executed batch_release */
        public array $batchDecisions = [],
    ) {}

    /**
     * True when the approval was recorded but a second one is still needed (PRD 11.3 step 6).
     */
    public function isPendingSecondApproval(): bool
    {
        return $this->decision === null && $this->batchDecisions === [] && $this->approvals < $this->requiredApprovals;
    }
}
