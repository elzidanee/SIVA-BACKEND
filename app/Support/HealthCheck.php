<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Reports database reachability and queue backlog for GET /health (PRD 14.2).
 */
final class HealthCheck
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @return array{status: 'ok'|'degraded', db: 'ok'|'down', queue: array{pending: int|null}}
     */
    public function report(): array
    {
        try {
            $this->db->select('select 1');
            $pending = (int) $this->db->table('jobs')->count();

            return ['status' => 'ok', 'db' => 'ok', 'queue' => ['pending' => $pending]];
        } catch (Throwable) {
            return ['status' => 'degraded', 'db' => 'down', 'queue' => ['pending' => null]];
        }
    }
}
