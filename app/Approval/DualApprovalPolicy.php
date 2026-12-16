<?php

declare(strict_types=1);

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\ProposalKind;
use App\Enums\UserRole;
use App\Models\Approval;
use App\Models\Claim;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Dual approval (PRD 11.3 step 6, 13): releasing a decision proposal for a claim with
 * total_amount ≥ DUAL_APPROVAL_THRESHOLD needs two `release` approvals from two different users,
 * and the second one must come from a supervisor or admin.
 */
final class DualApprovalPolicy
{
    public const REQUIRED_APPROVALS = 2;

    public function applies(Proposal $proposal, Claim $claim, string $action): bool
    {
        return $proposal->kind === ProposalKind::Decision
            && $action === DecisionAction::Release->value
            && bccomp($claim->total_amount, (string) config('siva.thresholds.dual_approval'), 2) >= 0;
    }

    /**
     * Refuses an approval that cannot count as the next release approval.
     *
     * @throws AuthorizationException
     */
    public function assertCanApprove(Proposal $proposal, User $approver): void
    {
        $previous = $this->releaseApprovals($proposal);

        if ($previous->isEmpty()) {
            return;
        }

        if ($previous->contains(fn (Approval $approval): bool => $approval->approver_id === $approver->id)) {
            throw new AuthorizationException('Persetujuan kedua harus dari pengguna lain.');
        }

        if (! $approver->role->isAtLeast(UserRole::Supervisor)) {
            throw new AuthorizationException('Persetujuan kedua untuk klaim bernilai besar harus dari supervisor.');
        }
    }

    public function releaseApprovalCount(Proposal $proposal): int
    {
        return $this->releaseApprovals($proposal)->pluck('approver_id')->unique()->count();
    }

    /**
     * Whether the recorded release approvals are enough to execute.
     */
    public function isSatisfied(Proposal $proposal): bool
    {
        $approvals = $this->releaseApprovals($proposal);

        return $approvals->pluck('approver_id')->unique()->count() >= self::REQUIRED_APPROVALS
            && $approvals->contains(fn (Approval $approval): bool => $approval->approver_role->isAtLeast(UserRole::Supervisor));
    }

    /**
     * @return Collection<int, Approval>
     */
    private function releaseApprovals(Proposal $proposal): Collection
    {
        return $proposal->approvals()->where('action', DecisionAction::Release->value)->orderBy('id')->get();
    }
}
