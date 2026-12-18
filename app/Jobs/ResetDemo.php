<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Approval\AuditLog;
use App\Support\DemoResetter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Resets the demo data for POST /admin/demo/reset. Seeding 300 claims takes about a minute, too
 * long for a request, so it runs on the worker. The reset is checked again here, in case
 * ALLOW_DEMO_RESET was turned off while the job waited.
 */
final class ResetDemo implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly ?int $requestedById = null) {}

    public function handle(DemoResetter $resetter, AuditLog $auditLog): void
    {
        if (! (bool) config('siva.demo.allow_reset')) {
            return;
        }

        $result = $resetter->reset();

        $auditLog->append(
            'demo.reset',
            $this->requestedById === null ? 'system' : 'user',
            $this->requestedById,
            'system',
            null,
            $result,
        );
    }
}
