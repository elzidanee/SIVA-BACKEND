<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Roles are hierarchical (PRD Bagian 4): each role holds every right of the roles below it.
 */
enum UserRole: string
{
    case Verifier = 'verifier';
    case Supervisor = 'supervisor';
    case Admin = 'admin';

    public function rank(): int
    {
        return match ($this) {
            self::Verifier => 1,
            self::Supervisor => 2,
            self::Admin => 3,
        };
    }

    public function isAtLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }
}
