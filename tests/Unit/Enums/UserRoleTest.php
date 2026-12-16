<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

final class UserRoleTest extends TestCase
{
    public function test_roles_are_hierarchical(): void
    {
        $this->assertTrue(UserRole::Admin->isAtLeast(UserRole::Supervisor));
        $this->assertTrue(UserRole::Supervisor->isAtLeast(UserRole::Supervisor));
        $this->assertFalse(UserRole::Verifier->isAtLeast(UserRole::Supervisor));
        $this->assertFalse(UserRole::Supervisor->isAtLeast(UserRole::Admin));
    }
}
