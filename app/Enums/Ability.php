<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Role-based abilities from the permission matrix (PRD Bagian 4 dan 14.2).
 * Each ability is granted to its minimum role and every role above it.
 */
enum Ability: string
{
    case RunAgent = 'run-agent';
    case ApproveProposal = 'approve-proposal';
    case ApproveBatch = 'approve-batch';
    case GiveSecondApproval = 'give-second-approval';
    case ViewAudit = 'view-audit';
    case ViewEvaluation = 'view-evaluation';
    case RunEvaluation = 'run-evaluation';
    case ResetDemo = 'reset-demo';
    case ManageRulePacks = 'manage-rule-packs';

    public function minimumRole(): UserRole
    {
        return match ($this) {
            self::RunAgent, self::ApproveProposal, self::ApproveBatch => UserRole::Verifier,
            self::GiveSecondApproval, self::ViewAudit, self::ViewEvaluation => UserRole::Supervisor,
            self::RunEvaluation, self::ResetDemo, self::ManageRulePacks => UserRole::Admin,
        };
    }
}
