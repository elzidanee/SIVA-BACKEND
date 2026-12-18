<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Approval\AuditLog;
use App\Enums\UserRole;
use App\Jobs\ResetDemo;
use App\Models\AuditLogEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * POST /admin/demo/reset (PRD 14.2): queues a demo reset for admins when ALLOW_DEMO_RESET=true.
 * The reset itself, run through the job, is covered by DemoResetTest.
 */
final class DemoResetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_may_reset(): void
    {
        Queue::fake([ResetDemo::class]);
        config(['siva.demo.allow_reset' => true]);

        $this->actingAs(User::factory()->role(UserRole::Supervisor)->create(), 'sanctum')
            ->postJson('/api/v1/admin/demo/reset')
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_reset_is_refused_when_disabled(): void
    {
        Queue::fake([ResetDemo::class]);
        config(['siva.demo.allow_reset' => false]);

        $this->actingAs(User::factory()->role(UserRole::Admin)->create(), 'sanctum')
            ->postJson('/api/v1/admin/demo/reset')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN')
            ->assertJsonPath('message', 'Reset demo dinonaktifkan. Set ALLOW_DEMO_RESET=true untuk mengizinkannya.');

        Queue::assertNothingPushed();
    }

    public function test_admin_queues_a_reset(): void
    {
        Queue::fake([ResetDemo::class]);
        config(['siva.demo.allow_reset' => true]);
        $admin = User::factory()->role(UserRole::Admin)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/demo/reset')
            ->assertAccepted()
            ->assertExactJson(['status' => 'queued']);

        Queue::assertPushed(ResetDemo::class, fn (ResetDemo $job): bool => $job->requestedById === $admin->id);
    }

    public function test_the_job_does_nothing_once_resets_are_disabled(): void
    {
        config(['siva.demo.allow_reset' => false]);
        $admin = User::factory()->role(UserRole::Admin)->create();
        app(AuditLog::class)->append('auth.login', 'user', $admin->id, 'user', $admin->id);

        app()->call([new ResetDemo($admin->id), 'handle']);

        $this->assertSame(['auth.login'], AuditLogEntry::query()->pluck('event')->all());
    }
}
