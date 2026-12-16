<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\ClaimStatus;
use PHPUnit\Framework\TestCase;

final class ClaimStatusTest extends TestCase
{
    public function test_allowed_transitions_follow_the_state_machine(): void
    {
        $this->assertTrue(ClaimStatus::Imported->canTransitionTo(ClaimStatus::Cleared));
        $this->assertTrue(ClaimStatus::Imported->canTransitionTo(ClaimStatus::Investigating));
        $this->assertTrue(ClaimStatus::Investigating->canTransitionTo(ClaimStatus::ReadyForReview));
        $this->assertTrue(ClaimStatus::ReadyForReview->canTransitionTo(ClaimStatus::Rejected));
        $this->assertTrue(ClaimStatus::Cleared->canTransitionTo(ClaimStatus::Released));
    }

    public function test_other_transitions_are_refused(): void
    {
        $this->assertFalse(ClaimStatus::Imported->canTransitionTo(ClaimStatus::Released));
        $this->assertFalse(ClaimStatus::Cleared->canTransitionTo(ClaimStatus::Rejected));
        $this->assertFalse(ClaimStatus::Held->canTransitionTo(ClaimStatus::Released));
        $this->assertTrue(ClaimStatus::Held->isTerminal());
    }
}
